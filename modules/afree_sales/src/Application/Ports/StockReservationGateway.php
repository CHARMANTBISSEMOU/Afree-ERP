<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Ports;

/** PROVISOIRE : à faire valider par le groupe 4 et le groupe 1. */
interface StockReservationGateway
{
    /** @return string référence de réservation. @throws DependencyError inventory.insufficient_stock ou inventory.unavailable */
    public function reserve(string $organizationId, ReservationRequest $request): string;

    /** Libère ce qui reste réservé. Rejouable sans effet. */
    public function release(string $organizationId, string $reservationReference, string $idempotencyKey): void;

    /** @return string référence de mouvement ; même clé = même référence, une seule sortie. */
    public function commit(string $organizationId, string $reservationReference, string $quantity, string $idempotencyKey): string;
}
