<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Purchase\Application\PurchaseOrderCsv;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class PurchaseOrderCsvTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    public function test_preview_creates_nothing_then_confirmation_creates_grouped_drafts_once_and_export_respects_filter(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org, '=Données sensibles');
        $supplier = app(SupplierQuery::class)->findById($org, $supplierId)->reference;
        $this->createProduct($org, 'RIZ-01');
        $this->createProduct($org, 'MAIS-01');
        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.order.create']);
        $this->get(route('purchase.orders.index'))->assertOk()->assertSee('Importer des commandes CSV')->assertSee('Exporter les commandes CSV');
        $this->get(route('purchase.orders.csv.template'))->assertOk()->assertDownload('modele-commandes-fournisseurs.csv');

        $rows = [
            ['TEST-1', $supplier, 'RIZ-01', '10', '5.25', '10', 'XAF', ''],
            ['TEST-1', $supplier, 'MAIS-01', '2', '10', '', 'XAF', ''],
            ['TEST-2', $supplier, 'RIZ-01', '1', '10', '', '', ''],
        ];
        $preview = $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv($rows)]);
        $preview->assertOk()->assertSee('2 brouillon(s) prêt(s) à créer')->assertSee('77.75 XAF');
        $this->assertDatabaseCount('purchase_orders', 0);
        $token = $preview->viewData('token');
        $confirm = ['token' => $token];

        $this->post(route('purchase.orders.csv.confirm'), $confirm)->assertRedirect(route('purchase.orders.index'));
        $this->assertDatabaseCount('purchase_orders', 2);
        $this->assertDatabaseHas('purchase_orders', [
            'organization_id' => $org, 'csv_import_key' => 'TEST-1', 'status' => 'draft', 'supplier_id' => $supplierId,
        ]);
        $this->assertDatabaseCount('purchase_order_lines', 3);
        $this->assertDatabaseCount('purchase_receipts', 0);

        $this->post(route('purchase.orders.csv.confirm'), $confirm)->assertSessionHasErrors('csv');
        $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv($rows)])
            ->assertOk()->assertSee('a déjà créé la commande')->assertDontSee('Créer les brouillons');
        $this->assertDatabaseCount('purchase_orders', 2);

        $export = $this->get(route('purchase.orders.csv.export', ['status' => 'draft']))->assertOk()->assertDownload('commandes-fournisseurs.csv');
        $body = $export->streamedContent();
        $this->assertStringContainsString('quantite_recue', $body);
        $this->assertStringContainsString('TEST-1', $body);
        $this->assertStringContainsString("'=Données sensibles", $body);
        $this->assertStringNotContainsString('TEST-1', $this->get(route('purchase.orders.csv.export', ['status' => 'received']))->streamedContent());
    }

    public function test_rejects_invalid_groups_and_checks_permissions_and_organization(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $supplier = app(SupplierQuery::class)->findById($org, $supplierId)->reference;
        $this->createProduct($org, 'RIZ-01');
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->get(route('purchase.orders.index'))->assertOk()->assertDontSee('Importer des commandes CSV');
        $this->get(route('purchase.orders.csv.export'))->assertOk();
        $this->get(route('purchase.orders.import'))->assertForbidden();
        $this->post(route('purchase.orders.csv.preview'))->assertForbidden();
        $this->post(route('purchase.orders.csv.confirm'))->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $this->get(route('purchase.orders.csv.export'))->assertForbidden();
        $good = ['TEST-1', $supplier, 'RIZ-01', '10', '5', '', 'XAF', ''];
        $bad = ['TEST-1', $supplier, 'ARTICLE-ABSENT', '4', '5', '', '', ''];
        $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv([$good, $bad])])
            ->assertOk()->assertSee('Ligne 3')->assertDontSee('Créer les brouillons');
        $this->assertDatabaseCount('purchase_orders', 0);

        $preview = $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv([$good])])->assertOk();
        $secondOrg = $this->createOrganization();
        $this->actingAsWithPermissions($secondOrg, ['purchase.order.create']);
        $this->post(route('purchase.orders.csv.confirm'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('csv');
        $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv([$good])])
            ->assertOk()->assertSee('Aucun fournisseur actif de cette organisation')->assertDontSee('Créer les brouillons');
    }

    public function test_no_partial_orders_when_a_product_is_no_longer_usable_at_confirmation(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $supplier = app(SupplierQuery::class)->findById($org, $supplierId)->reference;
        $this->createProduct($org, 'RIZ-01');
        $product = $this->createProduct($org, 'MAIS-01');
        $importer = $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $preview = $this->post(route('purchase.orders.csv.preview'), ['csv' => $this->csv([
            ['TEST-1', $supplier, 'RIZ-01', '10', '5', '', 'XAF', ''],
            ['TEST-2', $supplier, 'MAIS-01', '2', '10', '', 'XAF', ''],
        ])])->assertOk()->assertSee('2 brouillon(s) prêt(s) à créer');
        $this->assertNotNull($preview->viewData('token'));

        $this->actingAsWithPermissions($org, ['catalog.product.archive', 'catalog.product.read', ModuleLifecycle::permission('afree_catalog')]);
        $this->postJson('/api/v1/catalog/products/'.$product.'/archive')->assertSuccessful();
        $this->actingAs($importer)->withSession(['organization_id' => $org])
            ->post(route('purchase.orders.csv.confirm'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    private function csv(array $rows): UploadedFile
    {
        $content = "\xEF\xBB\xBF".implode(';', PurchaseOrderCsv::HEADERS)."\r\n";
        foreach ($rows as $row) {
            $content .= implode(';', $row)."\r\n";
        }
        return UploadedFile::fake()->createWithContent('commandes.csv', $content);
    }
}
