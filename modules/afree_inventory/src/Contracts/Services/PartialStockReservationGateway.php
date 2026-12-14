<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

interface PartialStockReservationGateway
{
    /**
     * Consomme une partie ou la totalité du reliquat et renvoie l’identifiant
     * stable du mouvement de sortie. Une même clé doit être réutilisée lors
     * du rejeu de la même ligne de livraison ; une autre ligne exige une autre clé.
     */
    public function commitPartial(
        string $organizationId,
        string $reservationId,
        string $quantity,
        string $idempotencyKey,
        ?int $userId = null,
    ): string;
}