<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/**
 * Base des événements publics crm.* (sauf LeadConverted, publié avant cette base et inchangé).
 * ShouldDispatchAfterCommit : rien n'est émis si la transaction est annulée.
 * Les charges utiles ne contiennent jamais de coordonnées (e-mail, téléphone).
 */
abstract class CrmEvent implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public readonly int $version;

    public function __construct(
        public readonly string $organizationId,
        public readonly int $actorUserId,
        public readonly string $correlationId,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
        $this->version = static::VERSION;
    }

    /** Nom public, par exemple « crm.opportunity.won ». */
    abstract public function name(): string;

    /** @return array<string, mixed> */
    abstract protected function payload(): array;

    /** @return array<string, mixed> charge utile publiée (contrat versionné) */
    public function toArray(): array
    {
        return [
            'eventId' => $this->eventId,
            'event' => $this->name(),
            'version' => $this->version,
            'occurredAt' => $this->occurredAt,
            'organizationId' => $this->organizationId,
            'correlationId' => $this->correlationId,
            'actorUserId' => $this->actorUserId,
        ] + $this->payload();
    }
}
