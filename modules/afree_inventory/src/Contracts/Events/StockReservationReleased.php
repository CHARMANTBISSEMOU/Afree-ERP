<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Publié après validation de la transaction, lorsqu'une réservation a été libérée.
 * Libérer rend la quantité de nouveau disponible : seul le réservé diminue.
 */
final readonly class StockReservationReleased implements ShouldDispatchAfterCommit
{
    public const NAME = 'inventory.stock.reservation_released';

    /**
     * @param string $quantity Chaîne décimale exacte (3 décimales), dans l'unité de Catalogue.
     * @param string $sourceReference Référence de source opaque fournie par l'appelant.
     */
    public function __construct(
        public string $organizationId,
        public string $reservationId,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
    ) {}
}
