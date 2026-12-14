<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Integration;

use Afree\Inventory\Contracts\Services\PartialStockReservationGateway;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Essai intégré du contrat public StockReservationGateway, appelé comme le feront
 * Ventes et Achats : par le conteneur, sans passer par l'API HTTP. Le vrai service,
 * le vrai schéma et la base de test sont utilisés, rien n'est simulé. Scénario du
 * cahier des charges (section 8) : 10 articles, réserver 4, refuser 7, confirmer,
 * rejouer sans second mouvement.
 */
final class StockReservationGatewayContractTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private string $organizationId;

    private string $productId;

    private string $warehouseId;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        $this->app->setLocale('fr');

        $this->organizationId = $this->createOrganization();
        $user = $this->loginWithPermissions($this->organizationId, ['inventory.warehouse.manage']);
        $this->userId = (int) $user->id;

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $this->productId = $this->createCatalogProduct($unitId, ['sku' => 'CAH-GW', 'name' => 'Cahier du contrat']);
        $this->warehouseId = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'GATEWAY',
            'name' => 'Dépôt du contrat',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $this->organizationId,
            'product_id' => $this->productId,
            'warehouse_id' => $this->warehouseId,
            'physical_qty' => '10.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_reserve_refuse_commit_and_replay_follow_the_documented_scenario(): void
    {
        $gateway = $this->gateway();

        $reservation = $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '4',
            'sales:ORDER-GW-1:LINE-1',
            'gw-reserve-1',
            $this->userId,
        );
        self::assertSame('reserved', $reservation->status);
        self::assertSame(4.0, (float) $reservation->quantity);
        $this->assertStock(10.0, 4.0);

        $replayed = $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '4',
            'sales:ORDER-GW-1:LINE-1',
            'gw-reserve-1',
            $this->userId,
        );
        self::assertSame($reservation->id, $replayed->id);
        $this->assertDatabaseCount('inventory_reservations', 1);
        $this->assertStock(10.0, 4.0);

        $this->assertInventoryError('inventory.insufficient_stock', 409, fn () => $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '7',
            'sales:ORDER-GW-2:LINE-1',
            'gw-reserve-too-many',
            $this->userId,
        ));
        $this->assertStock(10.0, 4.0);
        $this->assertDatabaseCount('inventory_reservations', 1);
        $this->assertDatabaseCount('inventory_movements', 0);

        $committed = $gateway->commit($this->organizationId, $reservation->id, 'gw-commit-1', $this->userId);
        self::assertSame('committed', $committed->status);
        $this->assertStock(6.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 1);

        $replayedCommit = $gateway->commit($this->organizationId, $reservation->id, 'gw-commit-1', $this->userId);
        self::assertSame($reservation->id, $replayedCommit->id);
        $this->assertStock(6.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', [
            'organization_id' => $this->organizationId,
            'product_id' => $this->productId,
            'type' => 'issue',
            'quantity' => '4.000',
            'source_reference' => 'sales:ORDER-GW-1:LINE-1',
            'status' => 'validated',
        ]);
    }

    public function test_release_gives_the_quantity_back_without_any_movement(): void
    {
        $gateway = $this->gateway();

        $reservation = $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '3',
            'sales:ORDER-GW-3:LINE-1',
            'gw-reserve-3',
            $this->userId,
        );
        $this->assertStock(10.0, 3.0);

        $released = $gateway->release($this->organizationId, $reservation->id, 'gw-release-3');
        self::assertSame('released', $released->status);
        $this->assertStock(10.0, 0.0);

        $replayed = $gateway->release($this->organizationId, $reservation->id, 'gw-release-3');
        self::assertSame('released', $replayed->status);
        $this->assertStock(10.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_an_idempotency_key_reused_with_other_data_is_refused(): void
    {
        $gateway = $this->gateway();

        $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '2',
            'sales:ORDER-GW-4:LINE-1',
            'gw-same-key',
            $this->userId,
        );

        $this->assertInventoryError('inventory.idempotency_conflict', 409, fn () => $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '3',
            'sales:ORDER-GW-4:LINE-1',
            'gw-same-key',
            $this->userId,
        ));
        $this->assertStock(10.0, 2.0);
        $this->assertDatabaseCount('inventory_reservations', 1);
    }

    public function test_a_reservation_is_invisible_to_another_organization(): void
    {
        $gateway = $this->gateway();

        $reservation = $gateway->reserve(
            $this->organizationId,
            $this->productId,
            $this->warehouseId,
            '2',
            'sales:ORDER-GW-5:LINE-1',
            'gw-reserve-5',
            $this->userId,
        );

        $otherOrganizationId = $this->createOrganization();

        $this->assertInventoryError('inventory.reservation_not_found', 404, fn () => $gateway->release(
            $otherOrganizationId,
            $reservation->id,
            'gw-foreign-release',
        ));
        $this->assertStock(10.0, 2.0);
    }

    public function test_partial_shipments_consume_only_their_quantity_and_are_replayable(): void
    {
        DB::table('inventory_stock_levels')->where('organization_id', $this->organizationId)
            ->update(['physical_qty' => '40.000']);
        $reservation = $this->gateway()->reserve(
            $this->organizationId, $this->productId, $this->warehouseId,
            '30', 'sales:COMMAND-30:LINE-1', 'reserve-30', $this->userId,
        );
        $partial = $this->app->make(PartialStockReservationGateway::class);
        $deliver = fn (string $quantity, string $key) => $partial->commitPartial(
            $this->organizationId, $reservation->id, $quantity, $key, $this->userId,
        );

        $first = $deliver('20', 'delivery-first');
        $this->assertStock(20.0, 10.0);
        $this->assertDatabaseHas('inventory_reservations', [
            'id' => $reservation->id, 'status' => 'reserved',
            'quantity' => '30.000', 'fulfilled_quantity' => '20.000',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => $first, 'type' => 'issue', 'quantity' => '20.000',
            'source_reference' => 'sales:COMMAND-30:LINE-1',
        ]);
        self::assertSame($first, $deliver('20.000', 'delivery-first'));
        $this->assertInventoryError('inventory.idempotency_conflict', 409, fn () => $deliver('19', 'delivery-first'));
        $this->assertInventoryError('inventory.quantity_exceeds_reservation', 409, fn () => $deliver('11', 'delivery-too-large'));
        $this->assertStock(20.0, 10.0);
        $this->assertDatabaseCount('inventory_movements', 1);

        $otherOrg = $this->createOrganization();
        $this->assertInventoryError('inventory.reservation_not_found', 404, fn () => $partial->commitPartial(
            $otherOrg, $reservation->id, '5', 'delivery-first', $this->userId,
        ));

        $last = $deliver('10', 'delivery-final');
        self::assertNotSame($first, $last);
        self::assertSame($first, $deliver('20', 'delivery-first'));
        self::assertSame($last, $deliver('10', 'delivery-final'));
        $this->assertStock(10.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_reservations', [
            'id' => $reservation->id, 'status' => 'committed', 'fulfilled_quantity' => '30.000',
        ]);
    }

    public function test_legacy_release_and_commit_use_only_the_reliquat(): void
    {
        $gateway = $this->gateway();
        $partial = $this->app->make(PartialStockReservationGateway::class);
        $reservation = $gateway->reserve(
            $this->organizationId, $this->productId, $this->warehouseId,
            '4', 'sales:COMMIT:LINE-1', 'reserve-to-commit', $this->userId,
        );
        $partial->commitPartial($this->organizationId, $reservation->id, '1', 'deliver-first');
        $gateway->commit($this->organizationId, $reservation->id, 'commit-reliquat');
        $this->assertStock(6.0, 0.0);

        $reservation = $gateway->reserve(
            $this->organizationId, $this->productId, $this->warehouseId,
            '4', 'sales:RELEASE:LINE-1', 'reserve-to-release', $this->userId,
        );
        $partial->commitPartial($this->organizationId, $reservation->id, '1', 'deliver-before-release');
        $gateway->release($this->organizationId, $reservation->id, 'release-reliquat');
        $this->assertStock(5.0, 0.0);
        $this->assertDatabaseCount('inventory_movements', 3);
    }


    private function gateway(): StockReservationGateway
    {
        return $this->app->make(StockReservationGateway::class);
    }

    private function assertInventoryError(string $errorCode, int $status, callable $call): void
    {
        try {
            $call();
        } catch (InventoryException $exception) {
            self::assertSame($errorCode, $exception->errorCode);
            self::assertSame($status, $exception->status);

            return;
        }

        self::fail('InventoryException attendue : '.$errorCode);
    }

    private function assertStock(float $physical, float $reserved): void
    {
        $level = DB::table('inventory_stock_levels')
            ->where('organization_id', $this->organizationId)
            ->where('product_id', $this->productId)
            ->first();

        self::assertNotNull($level);
        self::assertSame($physical, (float) $level->physical_qty);
        self::assertSame($reserved, (float) $level->reserved_qty);
        self::assertGreaterThanOrEqual(0.0, (float) $level->physical_qty - (float) $level->reserved_qty);
    }
}
