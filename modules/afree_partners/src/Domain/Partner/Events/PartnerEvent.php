<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/**
 * Base des événements du module. Rangés dans notre dossier Domain : M2-E, propriétaire de src/Contracts,
 * décidera de les promouvoir en contrats publics (voir docs/decisions-autonomes.md).
 * ShouldDispatchAfterCommit : rien n'est émis si la transaction est annulée.
 *
 * Concepts POO / PHP utilisés :
 * - Classe abstraite (abstract) : on ne peut pas l'instancier ; elle fixe la structure commune et impose aux filles des méthodes abstraites.
 * - Interface implémentée (implements ShouldDispatchAfterCommit) : un contrat sans code ; Laravel le lit pour attendre le commit avant d'émettre.
 * - Patron « méthode modèle » (template method) : toArray() est écrit une fois ici et appelle payload(), que chaque classe fille définit.
 * - Méthode protégée abstraite : payload() est visible des classes filles seulement, et obligatoire pour elles.
 */
abstract class PartnerEvent implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public readonly int $version;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $correlationId,
        public readonly string $reference,
        public readonly string $name,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
        $this->version = self::VERSION;
    }

    /** Nom public de l'événement, par exemple « partners.customer.created ». */
    abstract public function name(): string;

    /** Identifiant du partenaire, sous la clé customerId ou supplierId. */
    abstract public function partnerId(): string;

    /** @return array<string, mixed> charge utile publiée (contrat versionné) */
    public function toArray(): array
    {
        return array_filter([
            'eventId' => $this->eventId,
            'event' => $this->name(),
            'version' => $this->version,
            'occurredAt' => $this->occurredAt,
            'organizationId' => $this->organizationId,
            'correlationId' => $this->correlationId,
        ] + $this->payload(), static fn ($value) => $value !== null);
    }

    /** @return array<string, mixed> */
    abstract protected function payload(): array;
}
