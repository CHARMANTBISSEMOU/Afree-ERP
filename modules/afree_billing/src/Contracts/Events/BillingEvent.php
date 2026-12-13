<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/**
 * Classe de base des événements publics du module Facturation.
 * Tous les événements sont émis uniquement après validation de la transaction SQL.
 */
abstract class BillingEvent implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public readonly int $version;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $correlationId,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->utc()->toIso8601ZuluString('microsecond');
        $this->version = self::VERSION;
    }

    abstract public function name(): string;

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'eventId' => $this->eventId,
            'event' => $this->name(),
            'version' => $this->version,
            'occurredAt' => $this->occurredAt,
            'organizationId' => $this->organizationId,
            'correlationId' => $this->correlationId,
        ] + $this->payload(), static fn (mixed $value): bool => $value !== null);
    }

    /** @return array<string, mixed> */
    abstract protected function payload(): array;
}
