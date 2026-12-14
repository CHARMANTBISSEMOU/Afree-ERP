<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Integration;

use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Database\Seeders\InventoryDemoSeeder;
use Afree\Inventory\Infrastructure\Repositories\StockLevelStore;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CatalogIntegrationAndConcurrencyTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_inventory_migrations_can_roll_back_and_reapply(): void
    {
        $migrations = dirname(__DIR__, 2).'/migrations';

        $this->artisan('migrate:rollback', ['--path' => $migrations, '--realpath' => true])->assertSuccessful();
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('inventory_stock_levels'));
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('inventory_warehouses'));

        $this->artisan('migrate', ['--path' => $migrations, '--realpath' => true])->assertSuccessful();
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('inventory_warehouses'));
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('inventory_stock_levels'));
    }

    public function test_product_created_and_archived_events_preserve_history_and_block_new_operations(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $whId = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'PRINCIPAL',
            'name' => 'Entrepôt Principal',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId, ['sku' => 'STY-01', 'name' => 'Stylo bleu']);

        // ProductCreated a initialisé le niveau à 0.000 dans l'entrepôt par défaut
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org,
            'product_id' => $productId,
            'warehouse_id' => $whId,
            'physical_qty' => '0.000',
            'product_archived' => 0,
        ]);

        DB::table('inventory_stock_levels')
            ->where('organization_id', $org)
            ->where('product_id', $productId)
            ->where('warehouse_id', $whId)
            ->update(['physical_qty' => '15.000']);

        // Archivage via Catalogue
        $this->postJson('/api/v1/catalog/products/'.$productId.'/archive')->assertNoContent();

        // L'historique reste intact et visible
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org,
            'product_id' => $productId,
            'warehouse_id' => $whId,
            'physical_qty' => '15.000',
            'product_archived' => 1,
        ]);

        $availability = app(StockQuery::class)->getAvailability($org, $productId);
        $this->assertNotNull($availability);
        $this->assertTrue($availability->archived);
        $this->assertSame('15.000', $availability->totalPhysical);

        // Mais les nouvelles opérations sont refusées
        $this->assertFalse(app(StockQuery::class)->isAvailable($org, $productId, '1'));
        $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $productId,
            'warehouse_id' => $whId,
            'alert_threshold' => '2',
        ])->assertUnprocessable()->assertJsonPath('code', 'inventory.product_archived');
    }

    public function test_concurrent_level_creation_and_deterministic_locking_respect_unique_key(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $whA = $this->postJson('/api/v1/inventory/warehouses', ['code' => 'A', 'name' => 'Entrepôt A'])->assertCreated()->json('data.id');
        $whB = $this->postJson('/api/v1/inventory/warehouses', ['code' => 'B', 'name' => 'Entrepôt B'])->assertCreated()->json('data.id');
        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $prod1 = $this->createCatalogProduct($unitId, ['sku' => 'P1', 'name' => 'Produit 1']);
        $prod2 = $this->createCatalogProduct($unitId, ['sku' => 'P2', 'name' => 'Produit 2']);

        $store = app(StockLevelStore::class);

        DB::transaction(function () use ($store, $org, $whA, $whB, $prod1, $prod2): void {
            $locked1 = $store->lockOrCreate($org, [
                ['warehouse_id' => $whB, 'product_id' => $prod2],
                ['warehouse_id' => $whA, 'product_id' => $prod1],
                ['warehouse_id' => $whB, 'product_id' => $prod2],
            ]);
            $this->assertCount(2, $locked1);

            $locked2 = $store->lockOrCreate($org, [
                ['warehouse_id' => $whA, 'product_id' => $prod1],
                ['warehouse_id' => $whB, 'product_id' => $prod2],
            ]);
            $this->assertCount(2, $locked2);
        }, 3);

        // ProductCreated a initialisé prod1 et prod2 dans whA (sélectionné par priorité) => 2 lignes.
        // lockOrCreate ajoute (whB, prod2) sans dupliquer (whA, prod1) => 3 lignes au total.
        $this->assertSame(3, DB::table('inventory_stock_levels')->where('organization_id', $org)->count());
    }

    public function test_demo_seeder_populates_synthetic_warehouse_and_levels(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId, ['sku' => 'DEMO-1', 'name' => 'Cahier démo']);

        app(InventoryDemoSeeder::class)->run($org);

        $this->assertDatabaseHas('inventory_warehouses', [
            'organization_id' => $org,
            'code' => 'PRINCIPAL',
            'is_default' => 1,
        ]);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org,
            'product_id' => $productId,
            'physical_qty' => '10.000',
        ]);
    }
}
