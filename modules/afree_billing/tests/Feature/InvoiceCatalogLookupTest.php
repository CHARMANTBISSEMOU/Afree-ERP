<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceCatalogLookupTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_exact_barcode_precedes_sku_and_preserves_leading_zeros(): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_billing', 'active');
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_billing'), 'billing.invoice.create']);
        $unit = $this->createCatalogUnit();
        $product = $this->createCatalogProduct($unit, ['sku' => 'RIZ-TEST', 'name' => 'Riz Dorf', 'barcode' => '000543', 'standard_price' => '3800']);
        $sameSku = $this->createCatalogProduct($unit, ['sku' => '000543', 'name' => 'Sac différent', 'standard_price' => '4500']);

        $this->getJson(route('billing.invoices.catalog-article', ['code' => '000543']))
            ->assertOk()->assertJsonPath('data.id', $product)->assertJsonPath('data.name', 'Riz Dorf')
            ->assertJsonPath('data.unit_price', '3800')->assertJsonPath('data.currency', 'XAF');
        $this->getJson(route('billing.invoices.catalog-article', ['code' => 'riz-test']))
            ->assertOk()->assertJsonPath('data.id', $product);
        $this->getJson(route('billing.invoices.catalog-article', ['code' => '543']))
            ->assertNotFound();

        $this->getJson(route('billing.invoices.catalog-article', ['product_id' => $sameSku, 'quantity' => '2.5']))
            ->assertOk()->assertJsonPath('data.id', $sameSku)->assertJsonPath('data.unit_price', '4500');
        $this->getJson(route('billing.invoices.catalog-article', ['search' => 'riz']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $product);
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    public function test_lookup_rejects_foreign_archived_or_unpermitted_articles(): void
    {
        $org = $this->createOrganization();
        $other = $this->createOrganization();
        foreach ([$org, $other] as $workspace) {
            $this->setModuleState($workspace, 'afree_billing', 'active');
        }
        $rights = [ModuleLifecycle::permission('afree_billing'), 'billing.invoice.create'];
        $this->loginWithPermissions($other, $rights);
        $foreign = $this->createCatalogProduct($this->createCatalogUnit(), ['barcode' => '042']);
        $this->loginWithPermissions($org, $rights);
        $archived = $this->createCatalogProduct($this->createCatalogUnit(), ['barcode' => '087']);
        DB::table('catalog_products')->where('id', $archived)->update(['archived_at' => now()]);
        $this->getJson(route('billing.invoices.catalog-article', ['code' => '087']))->assertNotFound();
        $this->getJson(route('billing.invoices.catalog-article', ['product_id' => $foreign]))->assertNotFound();
        $this->getJson(route('billing.invoices.catalog-article', ['code' => '042']))->assertNotFound();

        $this->loginWithPermissions($org, $rights, includeCatalog: false);
        $this->getJson(route('billing.invoices.catalog-article', ['search' => '']))->assertForbidden();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_billing'), 'billing.invoice.read']);
        $this->getJson(route('billing.invoices.catalog-article', ['search' => '']))->assertForbidden();
        $this->loginWithPermissions($org, $rights);
        $this->setModuleState($org, 'afree_catalog', 'downloaded');
        $this->getJson(route('billing.invoices.catalog-article', ['search' => '']))->assertNotFound();
    }
}
