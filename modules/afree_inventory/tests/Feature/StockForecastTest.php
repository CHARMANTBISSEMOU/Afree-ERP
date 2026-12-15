<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Contracts\Services\ExpectedStockProvider;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Stock prévisionnel = disponible + attendu ; consommation moyenne et couverture en jours. */
final class StockForecastTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    private const WEB = '/espace/afree_inventory/';

    public function test_forecast_daily_usage_and_coverage(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create', 'inventory.reservation.manage']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $a = $this->warehouse($org, 'A');

        // Entrée 30, puis 2 sorties de 3 : physique 24, sorties = 6 sur 30 jours → 0,2 par jour.
        $this->post(self::WEB.'entrees', $this->form($product, $a, '30'))->assertRedirect();
        $this->postJson('/api/v1/inventory/movements', ['type' => 'issue', 'product_id' => $product, 'warehouse_id' => $a, 'quantity' => '3', 'reason' => 'Vente'], ['Idempotency-Key' => 's1'])->assertCreated();
        $this->postJson('/api/v1/inventory/movements', ['type' => 'issue', 'product_id' => $product, 'warehouse_id' => $a, 'quantity' => '3', 'reason' => 'Vente'], ['Idempotency-Key' => 's2'])->assertCreated();

        // Une vieille sortie (il y a 40 jours) ne compte pas dans la moyenne.
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product, 'warehouse_id' => $a,
            'type' => 'issue', 'quantity' => 100, 'reason' => 'Ancienne', 'status' => 'validated',
            'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40),
        ]);

        // Sans attendu : prévisionnel = disponible = 24 ; couverture = 24 / 0,2 = 120 jours.
        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame('24.000', $level['forecast_quantity']);
        $this->assertSame(120, $level['coverage_days']);

        // Une réservation de 4 réduit le disponible, donc le prévisionnel : 20 → 100 jours.
        DB::table('inventory_stock_levels')->where('product_id', $product)->update(['reserved_qty' => 4]);
        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame('20.000', $level['forecast_quantity']);
        $this->assertSame(100, $level['coverage_days']);

        // L'écran affiche les nouvelles colonnes.
        $this->get(self::WEB.'niveaux')->assertOk()
            ->assertSee('Prévisionnel')->assertSee('Couverture')->assertSee('100 j');
    }

    public function test_expected_quantity_is_added_to_the_forecast(): void
    {
        // Si un module fournit l'attendu (ex. 10 commandés au fournisseur), il s'ajoute au disponible.
        $this->app->instance(ExpectedStockProvider::class, new class implements ExpectedStockProvider {
            public function expectedQuantitiesByProduct(string $organizationId, array $productIds, ?string $warehouseId = null): array
            {
                return array_fill_keys($productIds, '10.000');
            }
        });

        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $a = $this->warehouse($org, 'A');
        $this->post(self::WEB.'entrees', $this->form($product, $a, '5'))->assertRedirect();

        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame('10.000', $level['expected_quantity']);
        $this->assertSame('15.000', $level['forecast_quantity']);
    }

    public function test_no_usage_means_no_coverage(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $a = $this->warehouse($org, 'A');
        $this->post(self::WEB.'entrees', $this->form($product, $a, '5'))->assertRedirect();

        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame('5.000', $level['forecast_quantity']);
        $this->assertNull($level['coverage_days']);
    }

    private function warehouse(string $org, string $code): string
    {
        $id = (string) Str::uuid();
        DB::table('inventory_warehouses')->insert([
            'id' => $id, 'organization_id' => $org, 'code' => $code, 'name' => 'Magasin '.$code, 'status' => 'active',
        ]);

        return $id;
    }

    private function form(string $product, string $warehouse, string $quantity): array
    {
        return [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => $quantity,
            'reason' => 'Test',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
