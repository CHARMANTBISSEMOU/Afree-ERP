<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/**
 * « crm.lead.converted » : un prospect est désormais rattaché à un client de Partenaires.
 * ShouldDispatchAfterCommit : rien n'est annoncé si la transaction de conversion est annulée.
 * Aucune donnée de contact n'est publiée : les autres modules lisent le client par CustomerQuery.
 */
final class LeadConverted implements ShouldDispatchAfterCommit
{
    public const NAME = 'crm.lead.converted';

    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public readonly int $version;

    /**
     * @param  bool  $reused  vrai si un client existant a été rattaché, faux si Partenaires l'a créé
     */
    public function __construct(
        public readonly string $organizationId,
        public readonly string $leadId,
        public readonly string $customerId,
        public readonly bool $reused,
        public readonly int $actorUserId,
        public readonly string $correlationId,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
        $this->version = self::VERSION;
    }

    /** @return array<string, mixed> charge utile publiée (contrat versionné) */
    public function toArray(): array
    {
        return [
            'eventId' => $this->eventId,
            'event' => self::NAME,
            'version' => $this->version,
            'occurredAt' => $this->occurredAt,
            'organizationId' => $this->organizationId,
            'correlationId' => $this->correlationId,
            'leadId' => $this->leadId,
            'customerId' => $this->customerId,
            'reused' => $this->reused,
            'actorUserId' => $this->actorUserId,
        ];
    }
}
