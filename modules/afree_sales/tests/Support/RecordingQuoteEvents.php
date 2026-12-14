<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Sales\Application\Ports\QuoteEvents;

/** Garde en mémoire les événements demandés, pour les vérifier. */
final class RecordingQuoteEvents implements QuoteEvents
{
    /** @var list<array{string, string, string, string}> */
    public array $accepted = [];

    public function accepted(string $organizationId, string $correlationId, string $quoteId, string $customerId): void
    {
        $this->accepted[] = [$organizationId, $correlationId, $quoteId, $customerId];
    }
}
