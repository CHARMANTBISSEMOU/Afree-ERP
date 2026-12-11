<?php

declare(strict_types=1);

namespace Afree\Sales\Stock\Data;

final readonly class StockAvailability
{
    public function __construct(
        public string $organizationId,
        public string $productRef,
        public bool $stockable,
        public float $availableQty,
        public float $reservedQty = 0.0,
    ) {
    }
}
