<?php

declare(strict_types=1);

namespace Afree\Sales\Stock;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Sales\Contracts\Dto\StockAvailability;
use Afree\Sales\Contracts\Dto\StockReservationRequest;
use Afree\Sales\Contracts\Dto\StockReservationResult;
use Afree\Sales\Contracts\Exceptions\InsufficientStockException;
use Afree\Sales\Contracts\Exceptions\NonStockableItemException;
use Afree\Sales\Contracts\Exceptions\ReservationNotFoundException;
use Afree\Sales\Contracts\Exceptions\StockBridgeException;
use Afree\Sales\Contracts\Services\StockBridge;
use Throwable;

/**
 * Adaptateur réel reliant afree_sales aux contrats publics de afree_inventory (groupe 4)
 * et afree_catalog (groupe 3).
 */
final class ModuleStockAdapter implements StockBridge
{
    public function __construct(
        private StockReservationGateway $reservations,
        private StockQuery $stockQuery,
        private ProductQuery $products,
    ) {
    }

    public function availability(string $organizationId, string $productRef): StockAvailability
    {
        $product = $this->products->findActive($organizationId, $productRef);
        if ($product !== null && !$product->isStockable()) {
            return new StockAvailability(
                organizationId: $organizationId,
                productRef: $productRef,
                stockable: false,
                availableQty: 0.0,
                reservedQty: 0.0,
            );
        }

        $level = $this->stockQuery->getAvailability($organizationId, $productRef);
        if ($level === null) {
            return new StockAvailability(
                organizationId: $organizationId,
                productRef: $productRef,
                stockable: $product?->isStockable() ?? true,
                availableQty: 0.0,
                reservedQty: 0.0,
            );
        }

        return new StockAvailability(
            organizationId: $organizationId,
            productRef: $productRef,
            stockable: !$level->archived && ($product?->isStockable() ?? true),
            availableQty: (float) $level->totalAvailable,
            reservedQty: (float) $level->totalReserved,
        );
    }

    public function reserve(StockReservationRequest $request): StockReservationResult
    {
        $warehouseId = $request->warehouseId;
        if ($warehouseId === null || trim($warehouseId) === '') {
            $defaultWarehouse = $this->stockQuery->resolveDefaultWarehouse($request->organizationId);
            if ($defaultWarehouse === null) {
                throw new StockBridgeException('Aucun entrepôt actif par défaut n’est configuré pour cette organisation.');
            }
            $warehouseId = $defaultWarehouse->id;
        }

        $quantity = $this->formatQuantity($request->quantity);
        $idempotencyKey = 'sales-res-'.hash('sha256', $request->idempotencyKey());

        try {
            $reservation = $this->reservations->reserve(
                organizationId: $request->organizationId,
                productId: $request->productRef,
                warehouseId: $warehouseId,
                quantity: $quantity,
                sourceReference: $request->sourceReference(),
                idempotencyKey: $idempotencyKey,
                userId: $request->userId,
            );
        } catch (Throwable $e) {
            $this->rethrowTranslated($e, $request->productRef, $request->quantity, $request->organizationId);
        }

        return new StockReservationResult(
            reservationRef: $reservation->id,
            organizationId: $request->organizationId,
            productRef: $reservation->productId,
            quantity: (float) $reservation->quantity,
            status: $reservation->status,
            warehouseId: $reservation->warehouseId,
        );
    }

    public function release(string $organizationId, string $reservationRef, string $reason = ''): void
    {
        $idempotencyKey = 'sales-rel-'.hash('sha256', $organizationId.'|'.$reservationRef);

        try {
            $this->reservations->release($organizationId, $reservationRef, $idempotencyKey);
        } catch (Throwable $e) {
            $this->rethrowTranslated($e, reservationRef: $reservationRef);
        }
    }

    public function commitDelivery(string $organizationId, string $reservationRef, ?float $deliveredQty = null, ?int $userId = null): void
    {
        if ($deliveredQty !== null) {
            throw new StockBridgeException('Le module Stocks (afree_inventory) valide la totalité de la réservation : passez null pour livrer.');
        }

        $idempotencyKey = 'sales-com-'.hash('sha256', $organizationId.'|'.$reservationRef);

        try {
            $this->reservations->commit($organizationId, $reservationRef, $idempotencyKey, $userId);
        } catch (Throwable $e) {
            $this->rethrowTranslated($e, reservationRef: $reservationRef);
        }
    }

    private function formatQuantity(float $quantity): string
    {
        $formatted = number_format($quantity, 3, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    private function rethrowTranslated(
        Throwable $e,
        string $productRef = '',
        float $requestedQty = 0.0,
        string $organizationId = '',
        string $reservationRef = '',
    ): never {
        $errorCode = property_exists($e, 'errorCode') ? (string) $e->errorCode : '';

        if ($errorCode === 'inventory.insufficient_stock') {
            $available = $organizationId !== '' && $productRef !== ''
                ? $this->availability($organizationId, $productRef)->availableQty
                : 0.0;

            throw new InsufficientStockException($productRef, $requestedQty, $available);
        }

        if ($errorCode === 'inventory.product_not_stockable') {
            throw new NonStockableItemException($productRef);
        }

        if ($errorCode === 'inventory.reservation_not_found') {
            throw new ReservationNotFoundException($reservationRef);
        }

        throw new StockBridgeException($e->getMessage(), 0, $e);
    }
}
