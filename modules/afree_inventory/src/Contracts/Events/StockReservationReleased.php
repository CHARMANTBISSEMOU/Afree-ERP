<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class StockReservationReleased implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $organizationId,
        public string $reservationId,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
    ) {}
}
