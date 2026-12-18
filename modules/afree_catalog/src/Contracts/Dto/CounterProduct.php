<?php

declare(strict_types=1);

namespace Afree\Catalog\Contracts\Dto;

/** The recorded standard selling price and tax, without price-list or volume rules. */
final readonly class CounterProduct
{
    public function __construct(
        public string $id,
        public string $sku,
        public string $name,
        public ?string $categoryId,
        public string $unitPrice,
        public string $taxRate,
        public string $currency,
    ) {}
}
