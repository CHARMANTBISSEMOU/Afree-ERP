<?php

declare(strict_types=1);

namespace Afree\Reporting\Testing;

/** Événement fictif : son contenu reste à valider avec le groupe 8 (Facturation). */
final readonly class FakePaymentReceived
{
    public function __construct(
        public string $eventId,
        public string $organizationId,
        public string $paymentId,
        public string $invoiceId,
        public int $amount,          // en unités mineures, jamais de float pour l'argent
        public string $currency,
        public string $occurredAt,   // UTC
    ) {}
}
