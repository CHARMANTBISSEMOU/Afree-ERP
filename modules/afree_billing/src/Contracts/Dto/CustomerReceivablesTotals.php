<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

/** Synthèse des créances et encaissements d'un client dans une devise. */
final readonly class CustomerReceivablesTotals
{
    public function __construct(
        public string $customerId,
        public string $currency,
        public int $openInvoicesCount,
        public int $overdueInvoicesCount,
        public int $totalBilledAmount,
        public int $totalPaidAmount,
        public int $totalOutstandingAmount,
        public int $totalOverdueAmount,
        public int $unallocatedCreditAmount,
    ) {}
}
