<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Contracts\Dto\DepartmentSummary;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Contracts\Services\DepartmentQuery;

/**
 * Faux contrat DepartmentQuery, réservé aux tests : on y déclare quels départements existent
 * dans quelle organisation, et lesquels sont supprimés. Il se comporte comme le vrai contrat.
 */
final class InMemoryDepartmentQuery implements DepartmentQuery
{
    /** @var array<string, array<string, DepartmentSummary>> */
    private array $items = [];

    public function add(string $organizationId, string $id, string $name, bool $deleted = false): void
    {
        $this->items[$organizationId][$id] = new DepartmentSummary($id, $name, null, null, $deleted);
    }

    public function findById(string $organizationId, string $id): ?DepartmentSummary
    {
        return $this->items[$organizationId][$id] ?? null;
    }

    public function exists(string $organizationId, string $id): bool
    {
        $department = $this->findById($organizationId, $id);

        return $department !== null && ! $department->deleted;
    }

    public function requireActive(string $organizationId, string $id): DepartmentSummary
    {
        $department = $this->findById($organizationId, $id);

        if ($department === null) {
            throw new DepartmentNotFound($id);
        }

        if ($department->deleted) {
            throw new DepartmentDeleted($id);
        }

        return $department;
    }

    public function listActive(string $organizationId): array
    {
        $list = array_values(array_filter(
            $this->items[$organizationId] ?? [],
            static fn (DepartmentSummary $department): bool => ! $department->deleted,
        ));

        usort($list, static fn (DepartmentSummary $a, DepartmentSummary $b): int => strcmp($a->name, $b->name));

        return $list;
    }
}