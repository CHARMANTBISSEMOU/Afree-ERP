<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\DepartmentRepository;

/**
 * Concepts POO / PHP utilisés :
 * - Faux objet (fake) : une version simplifiée d'une dépendance, réservée aux tests.
 *   Elle implémente la même interface que le vrai dépôt, mais range tout dans un tableau.
 * - clone : on garde et on rend des copies, comme le ferait une vraie base de données.
 *   Ainsi, un changement refusé par le service ne modifie pas le département enregistré.
 */
final class InMemoryDepartmentRepository implements DepartmentRepository
{
    /** @var array<string, Department> */
    private array $items = [];

    public function find(string $organizationId, string $id): ?Department
    {
        $department = $this->items[$id] ?? null;

        if ($department === null || $department->organizationId() !== $organizationId) {
            return null;
        }

        return clone $department;
    }

    public function findActiveByNameKey(string $organizationId, string $nameKey, ?string $exceptId = null): ?Department
    {
        foreach ($this->items as $department) {
            if (
                $department->organizationId() === $organizationId
                && ! $department->isDeleted()
                && $department->nameKey() === $nameKey
                && $department->id() !== $exceptId
            ) {
                return clone $department;
            }
        }

        return null;
    }

    public function save(Department $department): void
    {
        $this->items[$department->id()] = clone $department;
    }

    public function count(): int
    {
        return count($this->items);
    }
}