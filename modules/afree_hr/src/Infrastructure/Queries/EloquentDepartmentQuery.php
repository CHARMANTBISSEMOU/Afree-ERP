<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Queries;

use Afree\Hr\Contracts\Dto\DepartmentSummary;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Contracts\Services\DepartmentQuery;
use Afree\Hr\Infrastructure\Models\DepartmentRecord;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur fournira cette classe quand on demandera DepartmentQuery.
 * - Opérateur ternaire et opérateur ?? avec throw : on renvoie null (ou on lève une erreur) si la ligne
 *   est introuvable.
 * - DTO (objet de transfert) : les autres modules ne voient jamais le modèle Eloquent,
 *   seulement une copie immuable des données utiles.
 *
 * Lecture des départements pour les autres modules, toujours filtrée par organisation.
 */
final class EloquentDepartmentQuery implements DepartmentQuery
{
    public function findById(string $organizationId, string $id): ?DepartmentSummary
    {
        $record = $this->find($organizationId, $id);

        return $record === null ? null : $this->toSummary($record);
    }

    public function exists(string $organizationId, string $id): bool
    {
        $record = $this->find($organizationId, $id);

        return $record !== null && $record->deleted_at === null;
    }

    public function requireActive(string $organizationId, string $id): DepartmentSummary
    {
        $record = $this->find($organizationId, $id) ?? throw new DepartmentNotFound($id);

        if ($record->deleted_at !== null) {
            throw new DepartmentDeleted($id);
        }

        return $this->toSummary($record);
    }

    public function listActive(string $organizationId): array
    {
        if (! Str::isUuid($organizationId)) {
            return [];
        }

        $records = DepartmentRecord::query()
            ->forOrganization($organizationId)
            ->whereNull('deleted_at')
            ->get()
            // Le tri se fait en PHP, sans tenir compte de la casse ni des accents sur les majuscules,
            // ce que le tri de SQLite ne sait pas faire.
            ->sortBy(static fn (DepartmentRecord $record): string => mb_strtolower($record->name))
            ->values();

        return $records
            ->map(fn (DepartmentRecord $record): DepartmentSummary => $this->toSummary($record))
            ->all();
    }

    private function find(string $organizationId, string $id): ?DepartmentRecord
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($organizationId) || ! Str::isUuid($id)) {
            return null;
        }

        return DepartmentRecord::query()->forOrganization($organizationId)->find($id);
    }

    private function toSummary(DepartmentRecord $record): DepartmentSummary
    {
        return new DepartmentSummary(
            $record->id,
            $record->name,
            $record->description,
            $record->manager_user_id,
            $record->deleted_at !== null,
        );
    }
}