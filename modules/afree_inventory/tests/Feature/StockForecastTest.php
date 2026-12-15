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

        // Aucun module ne fournit l'attendu : l'API et l'écran le disent clairement.
        $this->assertFalse($level['forecast_includes_expected']);

        // L'écran affiche les nouvelles colonnes.
        $this->get(self::WEB.'niveaux')->assertOk()
            ->assertSee('Prévisionnel')->assertSee('Couverture')->assertSee('100 j')
            ->assertSee('Réceptions attendues non prises en compte');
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
        $this->assertTrue($level['forecast_includes_expected']);
        $this->get(self::WEB.'niveaux')->assertOk()->assertDontSee('Réceptions attendues non prises en compte');
    }

    public function test_small_consumption_still_gives_a_coverage(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $a = $this->warehouse($org, 'A');
        $this->post(self::WEB.'entrees', $this->form($product, $a, '10'))->assertRedirect();

        // 0,02 sorti en 30 jours : moins de 0,001 par jour. Avant, la moyenne arrondie à 0 effaçait la couverture.
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product, 'warehouse_id' => $a,
            'type' => 'issue', 'quantity' => 0.02, 'reason' => 'Échantillon', 'status' => 'validated',
            'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        ]);

        // Couverture calculée avant arrondi : 10 × 30 ÷ 0,02 = 15 000 jours.
        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame(15000, $level['coverage_days']);

        // 0,07 en 30 jours = 0,00233… par jour : 10 × 30 ÷ 0,07 = 4 285 jours (et non 10 ÷ 0,002 = 5 000).
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product, 'warehouse_id' => $a,
            'type' => 'issue', 'quantity' => 0.05, 'reason' => 'Échantillon', 'status' => 'validated',
            'created_at' => now()->subDays(1), 'updated_at' => now()->subDays(1),
        ]);
        $level = $this->getJson('/api/v1/inventory/stock')->assertOk()->json('data.0');
        $this->assertSame(4285, $level['coverage_days']);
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
