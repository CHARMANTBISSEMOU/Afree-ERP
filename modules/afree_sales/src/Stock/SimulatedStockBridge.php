<?php

declare(strict_types=1);

namespace Afree\Sales\Stock;

use Afree\Sales\Contracts\Dto\StockAvailability;
use Afree\Sales\Contracts\Dto\StockReservationRequest;
use Afree\Sales\Contracts\Dto\StockReservationResult;
use Afree\Sales\Contracts\Exceptions\InsufficientStockException;
use Afree\Sales\Contracts\Exceptions\NonStockableItemException;
use Afree\Sales\Contracts\Exceptions\ReservationNotFoundException;
use Afree\Sales\Contracts\Services\StockBridge;
use InvalidArgumentException;

final class SimulatedStockBridge implements StockBridge
{
    /** @var array<string, array<string, array{stockable:bool, on_hand:float, reserved:float}>> */
    private array $inventory = [];

    /** @var array<string, array{organization_id:string, product_ref:string, warehouse_id:string, quantity:float, status:string}> */
    private array $reservations = [];

    /** @var array<string, string> */
    private array $idempotencyIndex = [];

    private int $sequence = 0;

    public function seedItem(string $organizationId, string $productRef, float $onHand, bool $stockable = true): void
    {
        $this->inventory[$organizationId][$productRef] = [
            'stockable' => $stockable,
            'on_hand' => $onHand,
            'reserved' => 0.0,
        ];
    }

    public function availability(string $organizationId, string $productRef): StockAvailability
    {
        $item = $this->inventory[$organizationId][$productRef] ?? [
            'stockable' => true,
            'on_hand' => 0.0,
            'reserved' => 0.0,
        ];

        $available = $item['stockable'] ? max(0.0, $item['on_hand'] - $item['reserved']) : 0.0;

        return new StockAvailability(
            organizationId: $organizationId,
            productRef: $productRef,
            stockable: $item['stockable'],
            availableQty: $available,
            reservedQty: $item['reserved'],
        );
    }

    public function reserve(StockReservationRequest $request): StockReservationResult
    {
        $key = $request->idempotencyKey();
        if (isset($this->idempotencyIndex[$key])) {
            $ref = $this->idempotencyIndex[$key];
            $existing = $this->reservations[$ref];

            return new StockReservationResult(
                reservationRef: $ref,
                organizationId: $existing['organization_id'],
                productRef: $existing['product_ref'],
                quantity: $existing['quantity'],
                status: $existing['status'],
                warehouseId: $existing['warehouse_id'],
            );
        }

        $item = $this->inventory[$request->organizationId][$request->productRef] ?? [
            'stockable' => true,
            'on_hand' => 0.0,
            'reserved' => 0.0,
        ];

        if (!$item['stockable']) {
            throw new NonStockableItemException($request->productRef);
        }

        $available = max(0.0, $item['on_hand'] - $item['reserved']);
        if ($available < $request->quantity) {
            throw new InsufficientStockException($request->productRef, $request->quantity, $available);
        }

        $item['reserved'] += $request->quantity;
        $this->inventory[$request->organizationId][$request->productRef] = $item;

        $warehouseId = $request->warehouseId ?? 'SIM-WH-DEFAULT';
        $ref = sprintf('SIM-RES-%05d', ++$this->sequence);
        $this->reservations[$ref] = [
            'organization_id' => $request->organizationId,
            'product_ref' => $request->productRef,
            'warehouse_id' => $warehouseId,
            'quantity' => $request->quantity,
            'status' => 'reserved',
        ];
        $this->idempotencyIndex[$key] = $ref;

        return new StockReservationResult($ref, $request->organizationId, $request->productRef, $request->quantity, 'reserved', $warehouseId);
    }

    public function release(string $organizationId, string $reservationRef, string $reason = ''): void
    {
        $res = $this->reservations[$reservationRef] ?? null;
        if (!$res || $res['organization_id'] !== $organizationId || $res['status'] !== 'reserved') {
            throw new ReservationNotFoundException($reservationRef);
        }

        $this->inventory[$organizationId][$res['product_ref']]['reserved'] = max(
            0.0,
            $this->inventory[$organizationId][$res['product_ref']]['reserved'] - $res['quantity'],
        );
        $this->reservations[$reservationRef]['status'] = 'released';
    }

    public function commitDelivery(string $organizationId, string $reservationRef, ?float $deliveredQty = null, ?int $userId = null): void
    {
        $res = $this->reservations[$reservationRef] ?? null;
        if (!$res || $res['organization_id'] !== $organizationId || $res['status'] !== 'reserved') {
            throw new ReservationNotFoundException($reservationRef);
        }

        $qty = $deliveredQty ?? $res['quantity'];
        if ($qty <= 0.0 || $qty > $res['quantity']) {
            throw new InvalidArgumentException('La quantité livrée doit être comprise entre 0 et la quantité réservée.');
        }

        $item = &$this->inventory[$organizationId][$res['product_ref']];
        $item['reserved'] = max(0.0, $item['reserved'] - $res['quantity']);
        $item['on_hand'] = max(0.0, $item['on_hand'] - $qty);
        $this->reservations[$reservationRef]['status'] = 'delivered';
    }
}
