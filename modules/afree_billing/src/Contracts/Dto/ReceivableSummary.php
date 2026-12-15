<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

/** Instantané immuable d'une facture ouverte ou en retard (impayé client). */
final readonly class ReceivableSummary
{
    public function __construct(
        public string $invoiceId,
        public string $organizationId,
        public string $invoiceNumber,
        public string $customerId,
        public string $customerName,
        public ?string $customerReference,
        public string $currency,
        public string $status,
        public int $totalAmount,
        public int $paidAmount,
        public int $balanceAmount,
        public ?string $issueDate,
        public ?string $dueDate,
        public bool $isOverdue,
        public int $daysOverdue,
    ) {}
}
