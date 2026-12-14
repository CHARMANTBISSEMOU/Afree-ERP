<?php

declare(strict_types=1);

namespace Afree\Reporting\Testing;

/** Événement fictif : son contenu reste à valider avec le groupe 5 (Ventes). */
final readonly class FakeOrderValidated
{
    public function __construct(
        public string $eventId,
        public string $organizationId,
        public string $orderId,
        public int $amount,
        public string $currency,
        public string $occurredAt,   // UTC
    ) {}
}
