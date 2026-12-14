<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class InvoiceOverdue extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $customerId,
        public readonly string $customerName,
        public readonly string $dueDate,
        public readonly int $balanceAmount,
        public readonly string $balance,
        public readonly string $currency,
        public readonly int $daysOverdue,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.overdue';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'customerId' => $this->customerId,
            'customerName' => $this->customerName,
            'dueDate' => $this->dueDate,
            'balanceAmount' => $this->balanceAmount,
            'balance' => $this->balance,
            'currency' => $this->currency,
            'daysOverdue' => $this->daysOverdue,
        ];
    }
}
