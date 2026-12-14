<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class StockReceiptResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly string $movementReference,
        public readonly string $message,
    ) {}
}
