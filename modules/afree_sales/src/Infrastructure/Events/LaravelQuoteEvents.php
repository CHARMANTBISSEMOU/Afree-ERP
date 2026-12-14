<?php

declare(strict_types=1);

namespace Afree\Sales\Infrastructure\Events;

use Afree\Sales\Application\Ports\QuoteEvents;
use Afree\Sales\Contracts\Events\QuoteAccepted;

/** Émet QuoteAccepted ; l'événement attend lui-même la fin de la transaction (ShouldDispatchAfterCommit). */
final class LaravelQuoteEvents implements QuoteEvents
{
    public function accepted(string $organizationId, string $correlationId, string $quoteId, string $customerId): void
    {
        event(new QuoteAccepted($organizationId, $correlationId, $quoteId, $customerId));
    }
}
