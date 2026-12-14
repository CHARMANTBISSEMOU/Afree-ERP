<?php

declare(strict_types=1);

namespace Afree\Reporting\Testing;

/** Événement fictif : son contenu reste à valider avec le groupe 4 (Stocks). */
final readonly class FakeStockMovementRecorded
{
    public function __construct(
        public string $eventId,
        public string $organizationId,
        public string $movementId,
        public string $itemId,
        public string $quantity,
        public string $occurredAt,   // UTC
    ) {}
}
