<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class InvoiceCancelled extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly ?string $invoiceNumber,
        public readonly string $customerId,
        public readonly ?string $orderId,
        public readonly string $reason,
        public readonly string $cancelledAt,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.cancelled';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'customerId' => $this->customerId,
            'orderId' => $this->orderId,
            'reason' => $this->reason,
            'cancelledAt' => $this->cancelledAt,
        ];
    }
}
