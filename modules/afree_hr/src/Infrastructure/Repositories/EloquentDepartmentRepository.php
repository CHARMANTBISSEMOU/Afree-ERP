<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Repositories;

use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\DepartmentRepository;
use Afree\Hr\Infrastructure\Models\DepartmentRecord;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur de Laravel fournira cette classe quand on demandera DepartmentRepository.
 * - Opérateur ternaire et opérateur ??= : on renvoie null si la ligne est introuvable, et on crée une ligne
 *   seulement si elle n'existe pas encore.
 * - Conversion : le modèle Eloquent reste ici ; le reste du module ne manipule que l'entité Department.
 *
 * Accès aux départements dans la table hr_departments, toujours limité à une organisation.
 */
final class EloquentDepartmentRepository implements DepartmentRepository
{
    public function find(string $organizationId, string $id): ?Department
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($organizationId) || ! Str::isUuid($id)) {
            return null;
        }

        $record = DepartmentRecord::query()->forOrganization($organizationId)->find($id);

        return $record === null ? null : $this->toEntity($record);
    }

    public function findActiveByNameKey(string $organizationId, string $nameKey, ?string $exceptId = null): ?Department
    {
        if (! Str::isUuid($organizationId)) {
            return null;
        }

        $query = DepartmentRecord::query()->forOrganization($organizationId)->whereNull('deleted_at');

        if ($exceptId !== null && Str::isUuid($exceptId)) {
            $query->where('id', '!=', $exceptId);
        }

        // La comparaison se fait en PHP : lower() de SQLite ne gère pas les lettres accentuées.
        foreach ($query->get() as $record) {
            if (mb_strtolower($record->name) === $nameKey) {
                return $this->toEntity($record);
            }
        }

        return null;
    }

    public function save(Department $department): void
    {
        $record = Str::isUuid($department->id())
            ? DepartmentRecord::query()->find($department->id())
            : null;

        $record ??= new DepartmentRecord();

        $record->forceFill([
            'id' => $department->id(),
            'organization_id' => $department->organizationId(),
            'name' => $department->name(),
            'description' => $department->description(),
            'manager_user_id' => $department->managerUserId(),
            'deleted_at' => $department->deletedAt(),
        ])->save();
    }

    private function toEntity(DepartmentRecord $record): Department
    {
        return Department::restore(
            $record->id,
            $record->organization_id,
            $record->name,
            $record->description,
            $record->manager_user_id,
            $record->deleted_at,
        );
    }
}