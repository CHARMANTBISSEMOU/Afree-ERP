<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

use InvalidArgumentException;

final readonly class StockReservationRequest
{
    public function __construct(
        public string $organizationId,
        public string $orderRef,
        public string $lineRef,
        public string $productRef,
        public float $quantity,
        public ?string $warehouseId = null,
        public ?int $userId = null,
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

    public function sourceReference(): string
    {
        $ref = sprintf('sales:%s:%s', trim($this->orderRef), trim($this->lineRef));

        return substr($ref, 0, 120);
    }
}
