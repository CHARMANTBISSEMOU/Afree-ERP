<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class StockReceiptResult
{
    public function __construct(
        public readonly bool ,
        public readonly string ,
        public readonly string ,
    ) {}
}