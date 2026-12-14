<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

final class ProductRecord
{
    public function __construct(
        public readonly string $id,
        public readonly string $sku,
        public readonly string $label,
        public readonly string $type,
        public readonly string $unit,
        public readonly ?string $referencePurchasePrice = null,
    ) {}
}
