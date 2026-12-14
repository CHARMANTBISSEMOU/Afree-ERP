<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** lines : list<LineData> */
final readonly class QuoteData
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $number,
        public string $customerId,
        public QuoteStatus $status,
        public string $validUntil,
        public string $currency,
        public string $totalExclTax,
        public string $totalTax,
        public string $totalInclTax,
        public array $lines,
    ) {
        Decimal::assert($this->totalExclTax, $this->totalTax, $this->totalInclTax);
    }
}
