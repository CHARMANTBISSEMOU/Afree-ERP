<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

final readonly class StockReservationResult
{
    public function __construct(
        public string $reservationRef,
        public string $organizationId,
        public string $productRef,
        public float $quantity,
        public string $status = 'reserved',
        public ?string $warehouseId = null,
    ) {
    }
}
