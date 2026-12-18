<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CounterCheckoutTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_grid_filters_real_categories_and_scans_only_active_local_catalogue(): void
    {
        $local = $this->workspace();
        $remote = $this->workspace();
        $foreignCategory = $this->category($remote, 'Catégorie tierce');
        $this->loginWithPermissions($remote, $this->rights());
        $foreign = $this->createCatalogProduct($this->createCatalogUnit(), ['barcode' => '700999', 'category_id' => $foreignCategory]);

        $category = $this->category($local, 'Papeterie');
        $other = $this->category($local, 'Épicerie');
        $this->loginWithPermissions($local, $this->rights());
        $unit = $this->createCatalogUnit();
        $product = $this->createCatalogProduct($unit, ['sku' => 'CAHIER-LOCAL', 'barcode' => '000543', 'category_id' => $category, 'standard_price' => '3800']);
        $this->createCatalogProduct($unit, ['category_id' => $other]);
        $archive = $this->createCatalogProduct($unit, ['category_id' => $category, 'barcode' => '555666']);
        $this->createCatalogProduct($unit, ['name' => 'Article sans catégorie']);
        $this->createCatalogProduct($unit, ['name' => 'Tarif dans une autre devise', 'category_id' => $category, 'currency' => 'EUR']);
        DB::table('catalog_products')->where('id', $archive)->update(['archived_at' => now()]);

        $this->getJson(route('billing.invoices.catalog-grid', ['category' => $category]))
            ->assertOk()->assertJsonCount(2, 'categories')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product)->assertJsonPath('data.0.unit_price', '3800')
            ->assertJsonPath('data.0.category_id', $category)->assertJsonPath('meta.has_more', false);
        $this->getJson(route('billing.invoices.catalog-grid', ['category' => $foreignCategory]))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('billing.invoices.catalog-grid', ['category' => 'uncategorized']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Article sans catégorie');
        $this->getJson(route('billing.invoices.catalog-grid', ['search' => 'CAHIER-LOCAL']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $product);

        foreach (['000543', 'CAHIER-LOCAL'] as $code) {
            $this->getJson(route('billing.invoices.catalog-article', ['counter' => '1', 'code' => $code]))
                ->assertOk()->assertJsonPath('data.id', $product)->assertJsonPath('data.unit_price', '3800');
        }
        foreach (['700999', '555666'] as $code) {
            $this->getJson(route('billing.invoices.catalog-article', ['counter' => '1', 'code' => $code]))
                ->assertNotFound();
        }
        $this->getJson(route('billing.invoices.catalog-article', ['counter' => '1', 'product_id' => $foreign]))
            ->assertNotFound();

        $this->loginWithPermissions($local, $this->rights(), includeCatalog: false);
        $this->getJson(route('billing.invoices.catalog-grid'))->assertForbidden();
        $this->getJson(route('billing.invoices.catalog-article', ['counter' => '1', 'code' => '000543']))->assertForbidden();
    }

    public function test_counter_uses_stored_standard_price_and_tax_and_rejects_tampering_or_stale_totals(): void
    {
        $org = $this->workspace();
        $this->loginWithPermissions($org, $this->rights());
        $tax = (string) Str::uuid();
        DB::table('catalog_tax_rates')->insert([
            'id' => $tax, 'organization_id' => $org, 'name' => 'TVA de test', 'rate' => '19.250',
        ]);
        $product = $this->createCatalogProduct($this->createCatalogUnit(), [
            'sku' => 'CAISSE-QR', 'standard_price' => '1000', 'tax_rate_id' => $tax,
        ]);
        $tariff = (string) Str::uuid();
        DB::table('catalog_price_lists')->insert(['id' => $tariff, 'organization_id' => $org, 'name' => 'Règle de gros']);
        DB::table('catalog_price_list_items')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'price_list_id' => $tariff,
            'product_id' => $product, 'min_qty' => '1', 'unit_price' => '500',
        ]);
        $url = route('billing.invoices.store');
        $line = ['catalog_id' => $product, 'quantity' => '2,5', 'seen_unit_price' => '1000', 'seen_tax_rate' => '19.250'];
        $payload = ['counter' => '1', 'customer_id' => 'passage', 'lines' => [$line]];
        $this->getJson(route('billing.invoices.catalog-article', ['counter' => '1', 'code' => 'CAISSE-QR', 'quantity' => 2]))
            ->assertOk()->assertJsonPath('data.unit_price', '1000')->assertJsonPath('data.tax_rate', '19.250');

        $this->postJson($url, [...$payload, 'lines' => [array_merge($line, ['unit_price' => '1', 'tax_rate' => '0'])]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0');
        $this->postJson($url, [...$payload, 'lines' => [array_replace($line, ['seen_unit_price' => '999'])]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_id');
        $this->postJson($url, [...$payload, 'lines' => [$line, array_replace($line, ['catalog_id' => strtoupper($product)])]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_id');
        $this->postJson($url, [...$payload, 'lines' => [array_replace($line, ['quantity' => null])]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->assertDatabaseCount('billing_invoices', 0);

        $this->from(route('billing.invoices.create'))->post($url, [...$payload, 'lines' => [array_replace($line, ['seen_unit_price' => '999'])]])
            ->assertRedirect(route('billing.invoices.create'))->assertSessionHasErrors('lines.0.catalog_id');
        $this->get(route('billing.invoices.create'))->assertOk()->assertViewHas('counterLines', static fn (array $lines): bool =>
            ($lines[0]['product']['unit_price'] ?? '') === '1000' && ($lines[0]['quantity'] ?? '') === '2.5');
        $response = $this->postJson($url, $payload)->assertCreated()
            ->assertJsonPath('data.subtotal_amount', 2500)->assertJsonPath('data.tax_amount', 481)
            ->assertJsonPath('data.total_amount', 2981);
        $this->assertSame($response->json('data.id'), $response->json('data.customer_id'));
        $this->assertDatabaseHas('billing_invoice_lines', ['unit_price' => 1000, 'quantity' => 2.5, 'tax_rate' => 19.250]);

        $customer = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $customer, 'organization_id' => $org, 'reference' => 'CLI-CAISSE',
            'name' => 'Client connu', 'is_customer' => true, 'status' => 'active',
        ]);
        $this->postJson($url, [...$payload, 'customer_id' => $customer])->assertCreated()
            ->assertJsonPath('data.customer_id', $customer)->assertJsonPath('data.total_amount', 2981);
        $this->assertDatabaseHas('billing_invoices', ['customer_id' => $customer, 'customer_name' => 'Client connu']);
    }

    private function workspace(): string
    {
        $id = $this->createOrganization();
        $this->setModuleState($id, 'afree_billing', 'active');

        return $id;
    }

    private function rights(): array
    {
        return [ModuleLifecycle::permission('afree_billing'), 'billing.invoice.create', 'billing.invoice.read'];
    }

    private function category(string $organization, string $name): string
    {
        $id = (string) Str::uuid();
        DB::table('catalog_categories')->insert(['id' => $id, 'organization_id' => $organization, 'name' => $name]);

        return $id;
    }
}
