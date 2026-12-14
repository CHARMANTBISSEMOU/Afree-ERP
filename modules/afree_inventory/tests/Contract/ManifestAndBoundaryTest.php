<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Dto\StockAvailability;
use Afree\Inventory\Contracts\Dto\WarehouseStockLevel;
use Afree\Inventory\Contracts\Dto\WarehouseSummary;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ManifestAndBoundaryTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('m', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_manifest_entries_routes_services_and_openapi_are_consistent(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode((string) file_get_contents($root.'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertSame('afree_inventory', $manifest['id']);
        $this->assertSame('inventory_', $manifest['table_prefix']);
        $this->assertArrayHasKey('afree_base', $manifest['dependencies']['required']);
        $this->assertArrayHasKey('afree_catalog', $manifest['dependencies']['required']);

        foreach ([...$manifest['ui_extensions'], ...$manifest['menus']] as $entry) {
            $this->assertTrue(Route::has($entry['route']), 'Route manquante: '.$entry['route']);
            $this->assertContains($entry['permission'], $manifest['permissions']);
        }

        foreach ($manifest['services'] as $service) {
            $this->assertTrue($this->app->bound($service), 'Service non lié: '.$service);
        }

        $this->assertFileExists($root.'/'.$manifest['openapi']);
    }

    public function test_stock_query_contract_returns_dtos_and_isolates_organizations(): void
    {
        $orgA = $this->createOrganization();
        $orgB = $this->createOrganization();
        $this->loginWithPermissions($orgA, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $whId = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'MAIN',
            'name' => 'Principal',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId, ['sku' => 'CA-10', 'name' => 'Cahier contrat']);
        $serviceId = $this->createCatalogProduct($unitId, ['sku' => 'SV-10', 'name' => 'Service contrat', 'type' => 'service']);

        DB::table('inventory_stock_levels')
            ->where('organization_id', $orgA)
            ->where('product_id', $productId)
            ->where('warehouse_id', $whId)
            ->update(['physical_qty' => '10.000', 'reserved_qty' => '4.000']);

        $query = app(StockQuery::class);

        $default = $query->resolveDefaultWarehouse($orgA);
        $this->assertInstanceOf(WarehouseSummary::class, $default);
        $this->assertSame($whId, $default->id);

        $level = $query->getWarehouseLevel($orgA, $productId, $whId);
        $this->assertInstanceOf(WarehouseStockLevel::class, $level);
        $this->assertSame('6.000', $level->availableQuantity);

        $availability = $query->getAvailability($orgA, $productId);
        $this->assertInstanceOf(StockAvailability::class, $availability);
        $this->assertSame('6.000', $availability->totalAvailable);

        $this->assertTrue($query->isAvailable($orgA, $productId, '6', $whId));
        $this->assertFalse($query->isAvailable($orgA, $productId, '7', $whId));
        $this->assertFalse($query->isAvailable($orgA, $serviceId, '1'));
        $this->assertNull($query->getAvailability($orgA, $serviceId));

        // Isolation stricte orgB
        $this->assertNull($query->resolveDefaultWarehouse($orgB));
        $this->assertNull($query->getAvailability($orgB, $productId));
        $this->assertFalse($query->isAvailable($orgB, $productId, '1'));
    }

    public function test_inventory_module_never_queries_foreign_module_tables_directly(): void
    {
        $srcDir = dirname(__DIR__, 2).'/src';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($srcDir));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/\b(catalog_|partners_|sales_|purchases_|crm_|billing_|hr_)[a-z0-9_]+/i',
                $content,
                'Requête SQL ou référence directe de table étrangère interdite dans '.$file->getPathname()
            );
        }
    }
}
