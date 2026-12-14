<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

/** Instantané immuable d'une imputation de paiement sur une facture. */
final readonly class PaymentAllocationSummary
{
    public function __construct(
        public string $allocationId,
        public string $paymentId,
        public string $invoiceId,
        public string $invoiceNumber,
        public int $amount,
        public string $allocatedAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'allocationId' => $this->allocationId,
            'paymentId' => $this->paymentId,
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'amount' => $this->amount,
            'allocatedAt' => $this->allocatedAt,
        ];
    }
}
