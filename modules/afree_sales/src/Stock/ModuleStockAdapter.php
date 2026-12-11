<?php

declare(strict_types=1);

namespace Afree\Sales\Stock;

use Afree\Sales\Stock\Contracts\StockBridge;
use Afree\Sales\Stock\Data\StockAvailability;
use Afree\Sales\Stock\Data\StockReservationRequest;
use Afree\Sales\Stock\Data\StockReservationResult;
use Afree\Sales\Stock\Exceptions\StockBridgeException;

final class ModuleStockAdapter implements StockBridge
{
    public function __construct(
        // À typer avec le contrat réel de afree_stock (groupe 4) dès livraison.
        private object $stockContract,
    ) {
    }

    public function availability(string $organizationId, string $productRef): StockAvailability
    {
        throw new StockBridgeException('ModuleStockAdapter::availability() à raccorder sur afree_stock.');
    }

    public function reserve(StockReservationRequest $request): StockReservationResult
    {
        throw new StockBridgeException('ModuleStockAdapter::reserve() à raccorder sur afree_stock.');
    }

    public function release(string $organizationId, string $reservationRef, string $reason = ''): void
    {
        throw new StockBridgeException('ModuleStockAdapter::release() à raccorder sur afree_stock.');
    }

    public function commitDelivery(string $organizationId, string $reservationRef, ?float $deliveredQty = null): void
    {
        throw new StockBridgeException('ModuleStockAdapter::commitDelivery() à raccorder sur afree_stock.');
    }
}
