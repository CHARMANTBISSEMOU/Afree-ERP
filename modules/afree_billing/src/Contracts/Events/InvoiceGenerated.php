<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class InvoiceGenerated extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly string $customerId,
        public readonly ?string $orderId,
        public readonly string $source,
        public readonly int $totalAmount,
        public readonly string $currency,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.generated';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'customerId' => $this->customerId,
            'orderId' => $this->orderId,
            'source' => $this->source,
            'totalAmount' => $this->totalAmount,
            'currency' => $this->currency,
        ];
    }
}
