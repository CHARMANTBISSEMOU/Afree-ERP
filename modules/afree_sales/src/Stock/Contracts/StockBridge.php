<?php

declare(strict_types=1);

namespace Afree\Sales\Stock\Contracts;

use Afree\Sales\Stock\Data\StockAvailability;
use Afree\Sales\Stock\Data\StockReservationRequest;
use Afree\Sales\Stock\Data\StockReservationResult;

interface StockBridge
{
    /** Consulter l'état du stock d'un article pour une organisation. */
    public function availability(string $organizationId, string $productRef): StockAvailability;

    /** Réserver de manière idempotente la quantité d'une ligne de commande. */
    public function reserve(StockReservationRequest $request): StockReservationResult;

    /** Libérer une réservation active (annulation ou modification de commande). */
    public function release(string $organizationId, string $reservationRef, string $reason = ''): void;

    /** Confirmer la sortie définitive du stock lors de la livraison. */
    public function commitDelivery(string $organizationId, string $reservationRef, ?float $deliveredQty = null): void;
}
