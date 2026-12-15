<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

final readonly class InvoiceSummary
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $customerId,
        public ?string $customerName,
        public ?string $orderId,
        public ?string $number,
        public string $source,
        public string $status,
        public string $currency,
        public int $subtotalAmount,
        public int $taxAmount,
        public int $totalAmount,
        public ?string $issueDate,
        public ?string $dueDate,
    ) {}
}
