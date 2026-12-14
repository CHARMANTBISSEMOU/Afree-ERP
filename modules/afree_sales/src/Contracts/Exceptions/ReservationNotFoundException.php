<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Exceptions;

final class ReservationNotFoundException extends StockBridgeException
{
    public function __construct(public readonly string $reservationRef)
    {
        parent::__construct(sprintf('Réservation de stock introuvable ou clôturée : %s.', $reservationRef));
    }
}
