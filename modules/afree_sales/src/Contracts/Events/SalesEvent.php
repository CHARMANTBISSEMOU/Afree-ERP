<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/** Émis uniquement après le commit de la transaction. */
abstract class SalesEvent implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $correlationId,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
    }
}
