<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Domain\Team;
use Afree\Hr\Domain\TeamRepository;

/**
 * Concepts POO / PHP utilisés :
 * - Faux objet (fake) : une version simplifiée d'une dépendance, réservée aux tests.
 *   Elle implémente la même interface que le vrai dépôt, mais range tout dans un tableau.
 * - clone : on garde et on rend des copies, comme le ferait une vraie base de données.
 *   Ainsi, un changement refusé par le service ne modifie pas l'équipe enregistrée.
 */
final class InMemoryTeamRepository implements TeamRepository
{
    /** @var array<string, Team> */
    private array $items = [];

    public function find(string $organizationId, string $id): ?Team
    {
        $team = $this->items[$id] ?? null;

        if ($team === null || $team->organizationId() !== $organizationId) {
            return null;
        }

        return clone $team;
    }

    public function findByNameKey(
        string $organizationId,
        string $departmentId,
        string $nameKey,
        ?string $exceptId = null,
    ): ?Team {
        foreach ($this->items as $team) {
            if (
                $team->organizationId() === $organizationId
                && $team->departmentId() === $departmentId
                && $team->nameKey() === $nameKey
                && $team->id() !== $exceptId
            ) {
                return clone $team;
            }
        }

        return null;
    }

    public function save(Team $team): void
    {
        $this->items[$team->id()] = clone $team;
    }

    public function remove(Team $team): void
    {
        unset($this->items[$team->id()]);
    }

    public function count(): int
    {
        return count($this->items);
    }
}