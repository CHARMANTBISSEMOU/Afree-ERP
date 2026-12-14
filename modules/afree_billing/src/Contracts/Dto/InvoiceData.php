<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

final readonly class InvoiceData
{
    /**
     * @param array<string, string|null>|null $billingAddress
     * @param list<array<string, string>> $lines
     */
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $orderId,
        public string $customerId,
        public string $number,
        public string $orderNumber,
        public string $status,
        public string $customerName,
        public ?string $customerTaxId,
        public ?array $billingAddress,
        public string $currency,
        public string $subtotalAmount,
        public string $taxAmount,
        public string $totalAmount,
        public array $lines,
        public string $issueDate,
        public ?string $dueDate,
    ) {}
}
