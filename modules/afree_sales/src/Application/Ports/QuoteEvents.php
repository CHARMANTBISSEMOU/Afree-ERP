<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Ports;

/** Port d'émission des événements de devis. L'adaptateur Laravel émet après le commit. */
interface QuoteEvents
{
    public function accepted(string $organizationId, string $correlationId, string $quoteId, string $customerId): void;
}
