<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReservationFlowTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/inventory/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_reserve_release_and_commit_preserve_stock_and_are_idempotent(): void
    {
        $organizationId = $this->createOrganization();
        $this->loginWithPermissions($organizationId, ['inventory.stock.read', 'inventory.reservation.manage', 'inventory.warehouse.manage']);

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId, ['sku' => 'CAH-RES', 'name' => 'Cahier à réserver']);
        $warehouseId = $this->postJson(self::API.'warehouses', [
            'code' => 'RESERVE',
            'name' => 'Dépôt Réservations',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'physical_qty' => '10.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '4',
            'source_reference' => 'sales:ORDER-42:LINE-1',
        ];
        $created = $this->withHeader('Idempotency-Key', 'reserve-order-42-line-1')
            ->postJson(self::API.'reservations', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'reserved')
            ->json('data.id');

        $this->assertSame($created, $this->withHeader('Idempotency-Key', 'reserve-order-42-line-1')
            ->postJson(self::API.'reservations', $payload)
            ->assertCreated()
            ->json('data.id'));
        $this->assertStock($organizationId, $productId, 10.0, 4.0);
        $this->assertDatabaseCount('inventory_reservations', 1);
        $this->getJson(self::API.'reservations?product_id='.$productId.'&warehouse_id='.$warehouseId.'&status=reserved&from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeader('Idempotency-Key', 'reserve-too-many')
            ->postJson(self::API.'reservations', array_merge($payload, ['quantity' => '7']))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'inventory.insufficient_stock');
        $this->assertStock($organizationId, $productId, 10.0, 4.0);
        $this->assertDatabaseCount('inventory_reservations', 1);

        $this->withHeader('Idempotency-Key', 'release-order-42-line-1')
            ->postJson(self::API.'reservations/'.$created.'/release')
            ->assertOk()
            ->assertJsonPath('data.status', 'released');
        $this->withHeader('Idempotency-Key', 'release-order-42-line-1')
            ->postJson(self::API.'reservations/'.$created.'/release')
            ->assertOk()
            ->assertJsonPath('data.status', 'released');
        $this->assertStock($organizationId, $productId, 10.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $next = $this->withHeader('Idempotency-Key', 'reserve-order-43-line-1')
            ->postJson(self::API.'reservations', array_merge($payload, ['source_reference' => 'sales:ORDER-43:LINE-1']))
            ->assertCreated()
            ->json('data.id');
        $this->assertStock($organizationId, $productId, 10.0, 4.0);
        $this->postJson('/api/v1/catalog/products/'.$productId.'/archive')->assertNoContent();
        $this->withHeader('Idempotency-Key', 'reserve-after-archive')
            ->postJson(self::API.'reservations', array_merge($payload, ['quantity' => '1', 'source_reference' => 'sales:ORDER-44']))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'inventory.product_archived');

        $recordedEvents = 0;
        Event::listen(StockMovementRecorded::class, function () use (&$recordedEvents): void {
            $recordedEvents++;
        });
        DB::beginTransaction();
        $this->withHeader('Idempotency-Key', 'commit-that-rolls-back')
            ->postJson(self::API.'reservations/'.$next.'/commit')
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');
        $this->assertStock($organizationId, $productId, 6.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 1);
        DB::rollBack();

        $this->assertStock($organizationId, $productId, 10.0, 4.0);
        $this->assertDatabaseHas('inventory_reservations', ['id' => $next, 'status' => 'reserved']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(0, $recordedEvents);

        $this->withHeader('Idempotency-Key', 'commit-order-43-line-1')
            ->postJson(self::API.'reservations/'.$next.'/commit')
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');
        $this->withHeader('Idempotency-Key', 'commit-order-43-line-1')
            ->postJson(self::API.'reservations/'.$next.'/commit')
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');

        $this->assertStock($organizationId, $productId, 6.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', [
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'type' => 'issue',
            'quantity' => '4.000',
            'source_reference' => 'sales:ORDER-43:LINE-1',
            'status' => 'validated',
        ]);
    }

    public function test_idempotency_conflict_unit_precision_permissions_and_tenant_isolation(): void
    {
        $organizationId = $this->createOrganization();
        $this->loginWithPermissions($organizationId, ['inventory.reservation.manage', 'inventory.warehouse.manage']);

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId);
        $warehouseId = $this->postJson(self::API.'warehouses', [
            'code' => 'RESERVE-2',
            'name' => 'Dépôt Réservations 2',
        ])->assertCreated()->json('data.id');
        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'physical_qty' => '10.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '2',
            'source_reference' => 'sales:ORDER-50',
        ];
        $reservationId = $this->withHeader('Idempotency-Key', 'same-reservation-key')
            ->postJson(self::API.'reservations', $payload)
            ->assertCreated()
            ->json('data.id');

        $this->withHeader('Idempotency-Key', 'same-reservation-key')
            ->postJson(self::API.'reservations/'.$reservationId.'/release')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'inventory.idempotency_conflict');

        $this->withHeader('Idempotency-Key', 'same-reservation-key')
            ->postJson(self::API.'reservations', array_merge($payload, ['quantity' => '3']))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'inventory.idempotency_conflict');
        $this->assertStock($organizationId, $productId, 10.0, 2.0);

        $this->withHeader('Idempotency-Key', 'fractional-notebook')
            ->postJson(self::API.'reservations', array_merge($payload, ['quantity' => '2.5', 'source_reference' => 'sales:ORDER-51']))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'inventory.invalid_quantity');
        $this->withoutHeader('Idempotency-Key')->postJson(self::API.'reservations', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'inventory.idempotency_key_required');

        $otherOrganizationId = $this->createOrganization();
        $this->loginWithPermissions($otherOrganizationId, ['inventory.reservation.manage']);
        $this->getJson(self::API.'reservations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->withHeader('Idempotency-Key', 'foreign-release')
            ->postJson(self::API.'reservations/'.$reservationId.'/release')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'inventory.reservation_not_found');

        $this->loginWithPermissions($organizationId, []);
        $this->getJson(self::API.'reservations')->assertForbidden();
        $this->withHeader('Idempotency-Key', 'no-permission')
            ->postJson(self::API.'reservations', $payload)
            ->assertForbidden();
    }

    public function test_reservation_screen_lists_source_status_and_actions(): void
    {
        $organizationId = $this->createOrganization();
        $this->loginWithPermissions($organizationId, ['inventory.reservation.manage', 'inventory.warehouse.manage']);
        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $productId = $this->createCatalogProduct($unitId, ['sku' => 'CAH-SCREEN', 'name' => 'Cahier écran']);
        $warehouseId = $this->postJson(self::API.'warehouses', [
            'code' => 'SCREEN',
            'name' => 'Dépôt écran',
        ])->assertCreated()->json('data.id');
        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'physical_qty' => '8.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->withHeader('Idempotency-Key', 'screen-reservation')
            ->postJson(self::API.'reservations', [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'quantity' => '2',
                'source_reference' => 'sales:SCREEN-1',
            ])->assertCreated();

        $this->get('/espace/afree_inventory/reservations')
            ->assertOk()
            ->assertSee('Réservations')
            ->assertSee('sales:SCREEN-1')
            ->assertSee('CAH-SCREEN')
            ->assertSee('Dépôt écran')
            ->assertSee('Confirmer l’expédition')
            ->assertSee('Libérer');
    }

    private function assertStock(string $organizationId, string $productId, float $physical, float $reserved): void
    {
        $level = DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where('product_id', $productId)
            ->first();

        $this->assertNotNull($level);
        $this->assertSame($physical, (float) $level->physical_qty);
        $this->assertSame($reserved, (float) $level->reserved_qty);
        $this->assertGreaterThanOrEqual(0.0, (float) $level->physical_qty - (float) $level->reserved_qty);
    }
}
