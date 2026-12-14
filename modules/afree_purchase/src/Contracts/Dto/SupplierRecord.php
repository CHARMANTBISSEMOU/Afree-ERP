<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class SupplierRecord
{
    public function __construct(
        public readonly string ,
        public readonly string ,
        public readonly bool  = false,
        public readonly string  = 'XAF',
    ) {}
}