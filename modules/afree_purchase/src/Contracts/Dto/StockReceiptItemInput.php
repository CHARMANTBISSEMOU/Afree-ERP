<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class StockReceiptItemInput
{
    public function __construct(
        public readonly string $productId,
        public readonly string $quantity,
        public readonly string $unit,
        public readonly string $warehouseId,
        public readonly string $receiptLineReference,
        public readonly string $idempotencyKey,
    ) {}
}
