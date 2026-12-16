<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Alertes de stock : notification dans l'application quand un article passe sous son seuil. */
final class StockAlertTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    private const WEB = '/espace/afree_inventory/';

    public function test_crossing_the_threshold_creates_one_in_app_notification(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create', 'inventory.warehouse.manage']);
        $product = $this->createCatalogProduct($this->createCatalogUnit(), ['sku' => 'CAH-0001', 'name' => 'Cahier 100 pages']);
        $a = $this->warehouse($org, 'A');

        $this->post(self::WEB.'entrees', $this->form($product, $a, '10'))->assertRedirect();
        $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $product, 'warehouse_id' => $a, 'alert_threshold' => '5',
        ])->assertOk();

        // Au-dessus du seuil : aucune alerte.
        $this->get(self::WEB.'alertes')->assertOk()->assertSee('Aucune notification');
        $this->assertSame(0, DB::table('inventory_stock_alerts')->count());

        // Sortie de 6 : disponible 4 ≤ 5 → une notification non vue.
        $this->post(self::WEB.'sorties', $this->form($product, $a, '6'))->assertRedirect();
        $this->assertSame(1, DB::table('inventory_stock_alerts')->where('status', 'open')->count());

        // Elle se voit partout dans Stocks (bandeau + pastille) et sur l'écran Alertes.
        $this->get(self::WEB.'niveaux')->assertOk()->assertSee('1 nouvelle(s) alerte(s) de stock');
        $this->get(self::WEB.'alertes')->assertOk()
            ->assertSee('CAH-0001 · Cahier 100 pages')->assertSee('Nouvelle')->assertSee('Sous le seuil');

        // Encore une sortie : on est déjà sous le seuil → pas de 2e notification.
        $this->post(self::WEB.'sorties', $this->form($product, $a, '1'))->assertRedirect();
        $this->assertSame(1, DB::table('inventory_stock_alerts')->count());

        // Marquer comme vue : le bandeau disparaît.
        $alert = DB::table('inventory_stock_alerts')->value('id');
        $this->post(self::WEB."alertes/{$alert}/vue")->assertRedirect(self::WEB.'alertes');
        $this->assertSame('acknowledged', DB::table('inventory_stock_alerts')->value('status'));
        $this->get(self::WEB.'niveaux')->assertOk()->assertDontSee('nouvelle(s) alerte(s) de stock');

        // Remonter au-dessus puis redescendre : nouvelle notification.
        $this->post(self::WEB.'entrees', $this->form($product, $a, '10'))->assertRedirect(); // 13
        $this->post(self::WEB.'sorties', $this->form($product, $a, '10'))->assertRedirect(); // 3
        $this->assertSame(1, DB::table('inventory_stock_alerts')->where('status', 'open')->count());

        $this->post(self::WEB.'alertes/tout-vu')->assertRedirect();
        $this->assertSame(0, DB::table('inventory_stock_alerts')->where('status', 'open')->count());
    }

    public function test_alerts_are_isolated_by_organization_and_permission(): void
    {
        $org = $this->createOrganization();
        $other = $this->createOrganization();
        $otherWarehouse = $this->warehouse($other, 'X');
        $foreignAlert = (string) Str::uuid();
        DB::table('inventory_stock_alerts')->insert([
            'id' => $foreignAlert, 'organization_id' => $other, 'product_id' => (string) Str::uuid(),
            'warehouse_id' => $otherWarehouse, 'available_qty' => 1, 'alert_threshold' => 5,
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->get(self::WEB.'alertes')->assertOk()->assertSee('Aucune notification');
        $this->post(self::WEB."alertes/{$foreignAlert}/vue")->assertNotFound();
        $this->assertSame('open', DB::table('inventory_stock_alerts')->where('id', $foreignAlert)->value('status'));

        $this->loginWithPermissions($org, ['inventory.movement.create']);
        $this->get(self::WEB.'alertes')->assertForbidden();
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
