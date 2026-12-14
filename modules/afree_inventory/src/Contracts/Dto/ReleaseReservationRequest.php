<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

/**
 * Demande de libération d'une réservation. Libérer rend la quantité de nouveau disponible.
 */
final readonly class ReleaseReservationRequest
{
    /**
     * @param string $idempotencyKey Clé d'idempotence : un appel répété ne libère pas deux fois la même réservation.
     */
    public function __construct(
        public string $organizationId,
        public string $reservationId,
        public string $idempotencyKey,
    ) {}
}
