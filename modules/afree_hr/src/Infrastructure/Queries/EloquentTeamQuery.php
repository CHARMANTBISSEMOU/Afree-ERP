<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Queries;

use Afree\Hr\Contracts\Dto\TeamSummary;
use Afree\Hr\Contracts\Services\TeamQuery;
use Afree\Hr\Infrastructure\Models\TeamRecord;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur fournira cette classe quand on demandera TeamQuery.
 * - Opérateur ternaire : on renvoie null si la ligne est introuvable.
 * - Fonction fléchée (fn) : une petite fonction anonyme, ici pour transformer chaque ligne en résumé.
 *
 * Lecture des équipes, toujours filtrée par organisation.
 */
final class EloquentTeamQuery implements TeamQuery
{
    public function findById(string $organizationId, string $id): ?TeamSummary
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($organizationId) || ! Str::isUuid($id)) {
            return null;
        }

        $record = TeamRecord::query()->forOrganization($organizationId)->find($id);

        return $record === null ? null : $this->toSummary($record);
    }

    public function list(string $organizationId, ?string $departmentId = null): array
    {
        if (! Str::isUuid($organizationId)) {
            return [];
        }

        $query = TeamRecord::query()->forOrganization($organizationId);

        if ($departmentId !== null) {
            if (! Str::isUuid($departmentId)) {
                return [];
            }

            $query->where('department_id', $departmentId);
        }

        return $query
            ->get()
            // Le tri se fait en PHP, sans tenir compte de la casse, comme pour les départements.
            ->sortBy(static fn (TeamRecord $record): string => mb_strtolower($record->name))
            ->values()
            ->map(fn (TeamRecord $record): TeamSummary => $this->toSummary($record))
            ->all();
    }

    private function toSummary(TeamRecord $record): TeamSummary
    {
        return new TeamSummary(
            $record->id,
            $record->department_id,
            $record->name,
            $record->description,
            $record->lead_user_id,
        );
    }
}