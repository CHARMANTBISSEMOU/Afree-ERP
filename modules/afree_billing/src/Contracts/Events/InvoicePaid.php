<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class InvoicePaid extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $customerId,
        public readonly int $totalAmount,
        public readonly int $paidAmount,
        public readonly string $currency,
        public readonly string $paymentId,
        public readonly string $paidAt,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.paid';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'customerId' => $this->customerId,
            'totalAmount' => $this->totalAmount,
            'paidAmount' => $this->paidAmount,
            'currency' => $this->currency,
            'paymentId' => $this->paymentId,
            'paidAt' => $this->paidAt,
        ];
    }
}
