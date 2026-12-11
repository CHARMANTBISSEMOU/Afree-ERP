<?php

declare(strict_types=1);

namespace Afree\Sales\Stock\Data;

use InvalidArgumentException;

final readonly class StockReservationRequest
{
    public function __construct(
        public string $organizationId,
        public string $orderRef,
        public string $lineRef,
        public string $productRef,
        public float $quantity,
    ) {
        if ($organizationId === '' || $orderRef === '' || $lineRef === '' || $productRef === '') {
            throw new InvalidArgumentException('Les identifiants de réservation ne peuvent pas être vides.');
        }
        if ($quantity <= 0.0) {
            throw new InvalidArgumentException('La quantité à réserver doit être strictement positive.');
        }
    }

    public function idempotencyKey(): string
    {
        return $this->organizationId.'|'.$this->orderRef.'|'.$this->lineRef;
    }
}
