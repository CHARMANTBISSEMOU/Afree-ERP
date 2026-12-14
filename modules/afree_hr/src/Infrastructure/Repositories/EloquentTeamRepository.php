<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Repositories;

use Afree\Hr\Domain\Team;
use Afree\Hr\Domain\TeamRepository;
use Afree\Hr\Infrastructure\Models\TeamRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur de Laravel fournira cette classe quand on demandera TeamRepository.
 * - Transaction (DB::transaction) : les deux suppressions réussissent ensemble ou échouent ensemble.
 * - Conversion : le modèle Eloquent reste ici ; le reste du module ne manipule que l'entité Team.
 *
 * Accès aux équipes dans la table hr_teams, toujours limité à une organisation.
 */
final class EloquentTeamRepository implements TeamRepository
{
    public function find(string $organizationId, string $id): ?Team
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($organizationId) || ! Str::isUuid($id)) {
            return null;
        }

        $record = TeamRecord::query()->forOrganization($organizationId)->find($id);

        return $record === null ? null : $this->toEntity($record);
    }

    public function findByNameKey(
        string $organizationId,
        string $departmentId,
        string $nameKey,
        ?string $exceptId = null,
    ): ?Team {
        if (! Str::isUuid($organizationId) || ! Str::isUuid($departmentId)) {
            return null;
        }

        $query = TeamRecord::query()
            ->forOrganization($organizationId)
            ->where('department_id', $departmentId);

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

    public function save(Team $team): void
    {
        $record = Str::isUuid($team->id())
            ? TeamRecord::query()->find($team->id())
            : null;

        $record ??= new TeamRecord();

        $record->forceFill([
            'id' => $team->id(),
            'organization_id' => $team->organizationId(),
            'department_id' => $team->departmentId(),
            'name' => $team->name(),
            'description' => $team->description(),
            'lead_user_id' => $team->leadUserId(),
        ])->save();
    }

    public function remove(Team $team): void
    {
        if (! Str::isUuid($team->id()) || ! Str::isUuid($team->organizationId())) {
            return;
        }

        // Aucune clé étrangère entre nos tables : on retire aussi les membres de l'équipe,
        // pour ne laisser aucune ligne orpheline.
        DB::transaction(function () use ($team): void {
            DB::table('hr_team_members')
                ->where('organization_id', $team->organizationId())
                ->where('team_id', $team->id())
                ->delete();

            TeamRecord::query()
                ->forOrganization($team->organizationId())
                ->whereKey($team->id())
                ->delete();
        });
    }

    private function toEntity(TeamRecord $record): Team
    {
        return Team::restore(
            $record->id,
            $record->organization_id,
            $record->department_id,
            $record->name,
            $record->description,
            $record->lead_user_id,
        );
    }
}