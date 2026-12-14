<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

/**
 * Demande de confirmation d'expédition : la réservation devient une sortie, une seule fois.
 */
final readonly class CommitReservationRequest
{
    /**
     * @param string $idempotencyKey Clé d'idempotence : rejouer la confirmation ne crée pas une deuxième sortie.
     */
    public function __construct(
        public string $organizationId,
        public string $reservationId,
        public string $idempotencyKey,
    ) {}
}
