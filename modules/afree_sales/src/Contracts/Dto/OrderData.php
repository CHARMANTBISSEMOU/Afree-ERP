<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** lines : list<LineData> ; deliveredQuantities : array<lineId, décimal> */
final readonly class OrderData
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $number,
        public string $customerId,
        public ?string $quoteId,
        public OrderStatus $status,
        public BillingStatus $billingStatus,
        public string $currency,
        public string $totalExclTax,
        public string $totalTax,
        public string $totalInclTax,
        public array $lines,
        public array $deliveredQuantities,
    ) {
        Decimal::assert($this->totalExclTax, $this->totalTax, $this->totalInclTax);
    }
}
