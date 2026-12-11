<?php

declare(strict_types=1);

namespace Afree\Sales\Tests;

use Afree\Sales\Stock\Data\StockReservationRequest;
use Afree\Sales\Stock\Exceptions\InsufficientStockException;
use Afree\Sales\Stock\Exceptions\NonStockableItemException;
use Afree\Sales\Stock\Exceptions\ReservationNotFoundException;
use Afree\Sales\Stock\SalesStockCoordinator;
use Afree\Sales\Stock\SimulatedStockBridge;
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
}
