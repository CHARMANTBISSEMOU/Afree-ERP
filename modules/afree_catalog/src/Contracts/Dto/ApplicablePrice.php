<?php
declare(strict_types=1);

namespace Afree\Catalog\Contracts\Dto;

final readonly class ApplicablePrice
{
    public function __construct(
        public string $unitPriceExclTax,
        public string $currency,
        public string $taxRate,
        public string $unitPriceInclTax,
        public string $source,
        public ?string $priceListId,
        public string $unitTax = '0.00',
        public ?string $ruleId = null,
    ) {}
}
