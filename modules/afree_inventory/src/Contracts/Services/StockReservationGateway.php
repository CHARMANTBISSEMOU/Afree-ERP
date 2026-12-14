<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

use Afree\Inventory\Contracts\Dto\StockReservation;

interface StockReservationGateway
{
    /** Reserve une quantité disponible pour une référence opaque de Ventes ou d’Achats. */
    public function reserve(
        string $organizationId,
        string $productId,
        string $warehouseId,
        string $quantity,
        string $sourceReference,
        string $idempotencyKey,
        ?int $userId = null,
    ): StockReservation;

    /** Libère une réservation active sans modifier le stock physique. */
    public function release(string $organizationId, string $reservationId, string $idempotencyKey): StockReservation;

    /** Confirme une expédition et transforme la réservation en sortie physique une seule fois. */
    public function commit(
        string $organizationId,
        string $reservationId,
        string $idempotencyKey,
        ?int $userId = null,
    ): StockReservation;
}
