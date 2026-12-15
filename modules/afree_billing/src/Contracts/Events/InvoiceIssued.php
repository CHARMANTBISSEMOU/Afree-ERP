<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class InvoiceIssued extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $customerId,
        public readonly ?string $orderId,
        public readonly int $totalAmount,
        public readonly string $currency,
        public readonly string $issueDate,
        public readonly string $dueDate,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.issued';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'customerId' => $this->customerId,
            'orderId' => $this->orderId,
            'totalAmount' => $this->totalAmount,
            'currency' => $this->currency,
            'issueDate' => $this->issueDate,
            'dueDate' => $this->dueDate,
        ];
    }
}
