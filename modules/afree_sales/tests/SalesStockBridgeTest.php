<?php

declare(strict_types=1);

namespace Afree\Sales\Tests;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Dto\StockAvailability as InventoryAvailability;
use Afree\Inventory\Contracts\Dto\StockReservation as InventoryReservation;
use Afree\Inventory\Contracts\Dto\WarehouseStockLevel;
use Afree\Inventory\Contracts\Dto\WarehouseSummary;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Domain\InventoryException;
use Afree\Sales\Contracts\Dto\StockReservationRequest;
use Afree\Sales\Contracts\Exceptions\InsufficientStockException;
use Afree\Sales\Contracts\Exceptions\NonStockableItemException;
use Afree\Sales\Contracts\Exceptions\ReservationNotFoundException;
use Afree\Sales\Stock\ModuleStockAdapter;
use Afree\Sales\Stock\SalesStockCoordinator;
use Afree\Sales\Stock\SimulatedStockBridge;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SalesStockBridgeTest extends TestCase
{
    public function test_reserve_and_deliver_updates_stock_and_remains_idempotent(): void
    {
        $bridge = new SimulatedStockBridge();
        $org = '11111111-1111-1111-1111-111111111111';
        $bridge->seedItem($org, 'CAHIER-100', 10.0);

        $req = new StockReservationRequest($org, 'CMD-001', 'L1', 'CAHIER-100', 4.0);
        $first = $bridge->reserve($req);
        $second = $bridge->reserve($req);

        self::assertSame($first->reservationRef, $second->reservationRef);
        self::assertSame(6.0, $bridge->availability($org, 'CAHIER-100')->availableQty);
        self::assertSame(4.0, $bridge->availability($org, 'CAHIER-100')->reservedQty);

        $bridge->commitDelivery($org, $first->reservationRef);

        $after = $bridge->availability($org, 'CAHIER-100');
        self::assertSame(6.0, $after->availableQty);
        self::assertSame(0.0, $after->reservedQty);
    }

    public function test_failed_multi_line_order_rolls_back_previous_reservations_and_skips_services(): void
    {
        $bridge = new SimulatedStockBridge();
        $org = '11111111-1111-1111-1111-111111111111';
        $bridge->seedItem($org, 'RAMETTE-A4', 10.0, stockable: true);
        $bridge->seedItem($org, 'LIVRAISON-EXPRESS', 0.0, stockable: false);
        $bridge->seedItem($org, 'STYLO-BLEU', 1.0, stockable: true);

        $coordinator = new SalesStockCoordinator($bridge);

        try {
            $coordinator->reserveOrderLines($org, 'CMD-002', [
                ['line_ref' => 'L1', 'product_ref' => 'RAMETTE-A4', 'quantity' => 3],
                ['line_ref' => 'L2', 'product_ref' => 'LIVRAISON-EXPRESS', 'quantity' => 1],
                ['line_ref' => 'L3', 'product_ref' => 'STYLO-BLEU', 'quantity' => 5],
            ]);
            self::fail('Une exception InsufficientStockException était attendue.');
        } catch (InsufficientStockException) {
            self::assertSame(10.0, $bridge->availability($org, 'RAMETTE-A4')->availableQty);
            self::assertSame(0.0, $bridge->availability($org, 'RAMETTE-A4')->reservedQty);
        }
    }

    public function test_cannot_reserve_non_stockable_directly_and_cannot_cross_organizations(): void
    {
        $bridge = new SimulatedStockBridge();
        $orgA = '11111111-1111-1111-1111-111111111111';
        $orgB = '22222222-2222-2222-2222-222222222222';
        $bridge->seedItem($orgA, 'CAHIER-100', 8.0);
        $bridge->seedItem($orgA, 'FORMATION', 0.0, stockable: false);

        self::assertSame(8.0, $bridge->availability($orgA, 'CAHIER-100')->availableQty);
        self::assertSame(0.0, $bridge->availability($orgB, 'CAHIER-100')->availableQty);

        $res = $bridge->reserve(new StockReservationRequest($orgA, 'CMD-003', 'L1', 'CAHIER-100', 2.0));

        try {
            $bridge->release($orgB, $res->reservationRef);
            self::fail('Une exception ReservationNotFoundException était attendue pour une autre organisation.');
        } catch (ReservationNotFoundException) {
            self::assertTrue(true);
        }

        $this->expectException(NonStockableItemException::class);
        $bridge->reserve(new StockReservationRequest($orgA, 'CMD-004', 'L1', 'FORMATION', 1.0));
    }

    public function test_module_stock_adapter_integrates_with_inventory_and_catalog_contracts(): void
    {
        if (!interface_exists(StockReservationGateway::class)
            || !interface_exists(StockQuery::class)
            || !interface_exists(ProductQuery::class)) {
            self::markTestSkipped('afree_inventory non présent dans ce checkout.');
        }

        $orgId = '11111111-1111-1111-1111-111111111111';
        $productId = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
        $serviceId = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
        $warehouseId = 'cccccccc-cccc-cccc-cccc-cccccccccccc';

        $products = new class($productId, $serviceId) implements ProductQuery {
            public function __construct(private string $p, private string $s) {}
            public function findActive(string $organizationId, string $productId): ?ProductSummary
            {
                if ($productId === $this->p) {
                    return new ProductSummary($this->p, 'SKU1', 'Cahier', 'stockable', 'u1', null, false);
                }
                if ($productId === $this->s) {
                    return new ProductSummary($this->s, 'SVC1', 'Livraison', 'service', 'u1', null, false);
                }
                return null;
            }
            public function findHistorical(string $organizationId, string $productId): ?ProductSummary { return null; }
            public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary { return null; }
            public function searchActive(string $organizationId, string $search, int $limit = 20): array { return []; }
        };

        $stockQuery = new class($productId, $warehouseId) implements StockQuery {
            public function __construct(private string $p, private string $w) {}
            public function getAvailability(string $organizationId, string $productId, ?string $warehouseId = null): ?InventoryAvailability
            {
                if ($productId !== $this->p) {
                    return null;
                }
                return new InventoryAvailability($organizationId, $this->p, 'SKU1', 'Cahier', 'PCS', false, '10.000', '0.000', '10.000', null, false, []);
            }
            public function getWarehouseLevel(string $organizationId, string $productId, string $warehouseId): ?WarehouseStockLevel { return null; }
            public function isAvailable(string $organizationId, string $productId, string $quantity, ?string $warehouseId = null): bool { return true; }
            public function listWarehouses(string $organizationId, bool $activeOnly = true): array { return []; }
            public function resolveDefaultWarehouse(string $organizationId): ?WarehouseSummary
            {
                return new WarehouseSummary($this->w, 'MAIN', 'Principal', null, 'active', true, 1);
            }
        };

        $gateway = new class() implements StockReservationGateway {
            public function reserve(string $organizationId, string $productId, string $warehouseId, string $quantity, string $sourceReference, string $idempotencyKey, ?int $userId = null): InventoryReservation
            {
                if ((float) $quantity > 10.0) {
                    throw new InventoryException('inventory.insufficient_stock', 'Stock disponible insuffisant.', 409);
                }
                $now = new DateTimeImmutable();
                return new InventoryReservation('dddddddd-dddd-dddd-dddd-dddddddddddd', $productId, $warehouseId, $quantity, $sourceReference, 'reserved', $now, $now);
            }
            public function release(string $organizationId, string $reservationId, string $idempotencyKey): InventoryReservation
            {
                $now = new DateTimeImmutable();
                return new InventoryReservation($reservationId, 'p', 'w', '4.000', 'ref', 'released', $now, $now);
            }
            public function commit(string $organizationId, string $reservationId, string $idempotencyKey, ?int $userId = null): InventoryReservation
            {
                $now = new DateTimeImmutable();
                return new InventoryReservation($reservationId, 'p', 'w', '4.000', 'ref', 'committed', $now, $now);
            }
        };

        $adapter = new ModuleStockAdapter($gateway, $stockQuery, $products);
        self::assertFalse($adapter->availability($orgId, $serviceId)->stockable);
        self::assertSame(10.0, $adapter->availability($orgId, $productId)->availableQty);

        $res = $adapter->reserve(new StockReservationRequest($orgId, 'CMD-100', 'L1', $productId, 4.0, userId: 7));
        self::assertSame('dddddddd-dddd-dddd-dddd-dddddddddddd', $res->reservationRef);
        self::assertSame($warehouseId, $res->warehouseId);

        $adapter->commitDelivery($orgId, $res->reservationRef, null, 7);
        $adapter->release($orgId, $res->reservationRef);

        $this->expectException(InsufficientStockException::class);
        $adapter->reserve(new StockReservationRequest($orgId, 'CMD-101', 'L1', $productId, 99.0));
    }
}
