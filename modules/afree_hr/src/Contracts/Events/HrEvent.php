<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Events;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Classe abstraite (abstract) : on ne peut pas l'instancier ; elle fixe la structure commune
 *   et impose aux classes filles les méthodes abstraites.
 * - Interface ShouldDispatchAfterCommit : un contrat sans code. Laravel le lit pour attendre
 *   le commit de la transaction avant d'émettre l'événement.
 * - Patron méthode modèle : toArray() est écrit une seule fois ici et appelle payload(),
 *   que chaque classe fille définit.
 * - Méthode protégée abstraite : payload() est visible des classes filles seulement,
 *   et obligatoire pour elles.
 *
 * Base des événements publics du module afree_hr : les autres modules peuvent les écouter.
 */
abstract class HrEvent implements ShouldDispatchAfterCommit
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
        $this->occurredAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s.u\Z');
        $this->version = self::VERSION;
    }

    /** Nom public de l'événement, par exemple « hr.department.created ». */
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
        ] + $this->payload(), static fn ($value) => $value !== null);
    }

    /** @return array<string, mixed> */
    abstract protected function payload(): array;
}