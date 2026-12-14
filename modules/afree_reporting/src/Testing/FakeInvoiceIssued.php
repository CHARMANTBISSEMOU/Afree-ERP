<?php

declare(strict_types=1);

namespace Afree\Reporting\Testing;

/** Événement fictif : son contenu reste à valider avec le groupe 8 (Facturation). */
final readonly class FakeInvoiceIssued
{
    public function __construct(
        public string $eventId,
        public string $organizationId,
        public string $invoiceId,
        public int $amount,
        public string $currency,
        public string $occurredAt,   // UTC
    ) {}
}
