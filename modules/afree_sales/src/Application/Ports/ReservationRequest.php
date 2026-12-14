<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Ports;

use Afree\Sales\Contracts\Dto\Decimal;

final readonly class ReservationRequest
{
    public function __construct(
        public string $productId,
        public string $quantity,
        public string $unit,
        public string $warehouseId,
        public string $orderId,
        public string $idempotencyKey,
    ) {
        Decimal::assert($this->quantity);
    }
}
