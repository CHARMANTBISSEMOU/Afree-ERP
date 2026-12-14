<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class SupplierRecord
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly bool $isArchived = false,
        public readonly string $currency = 'XAF',
    ) {}
}
