<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

final class CreditNoteIssued extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $creditNoteId,
        public readonly string $creditNoteNumber,
        public readonly string $invoiceId,
        public readonly int $amount,
        public readonly string $currency,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.credit_note.issued';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'creditNoteId' => $this->creditNoteId,
            'creditNoteNumber' => $this->creditNoteNumber,
            'invoiceId' => $this->invoiceId,
            'amount' => $this->amount,
            'currency' => $this->currency,
        ];
    }
}
