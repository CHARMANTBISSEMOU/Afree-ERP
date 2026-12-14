<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Repositories;

use Afree\Hr\Domain\TeamMemberRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur de Laravel fournira cette classe quand on demandera TeamMemberRepository.
 * - Query builder (DB::table) : des requêtes écrites en PHP, sans modèle, adaptées à une table de liaison simple.
 * - Garde sur les identifiants : un texte qui n'est pas un uuid ne peut pas correspondre à une ligne,
 *   et PostgreSQL refuserait de le comparer à une colonne uuid.
 *
 * Accès aux membres des équipes dans la table hr_team_members, toujours limité à une organisation.
 */
final class EloquentTeamMemberRepository implements TeamMemberRepository
{
    private const TABLE = 'hr_team_members';

    public function exists(string $organizationId, string $teamId, int $userId): bool
    {
        if (! $this->validIds($organizationId, $teamId)) {
            return false;
        }

        return $this->scope($organizationId, $teamId)->where('user_id', $userId)->exists();
    }

    public function add(string $organizationId, string $teamId, int $userId, ?int $actorUserId = null): void
    {
        DB::table(self::TABLE)->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => $organizationId,
            'team_id' => $teamId,
            'user_id' => $userId,
            'created_by' => $actorUserId,
            'updated_by' => $actorUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function remove(string $organizationId, string $teamId, int $userId): void
    {
        if (! $this->validIds($organizationId, $teamId)) {
            return;
        }

        $this->scope($organizationId, $teamId)->where('user_id', $userId)->delete();
    }

    public function userIdsOf(string $organizationId, string $teamId): array
    {
        if (! $this->validIds($organizationId, $teamId)) {
            return [];
        }

        return $this->scope($organizationId, $teamId)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function scope(string $organizationId, string $teamId): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABLE)
            ->where('organization_id', $organizationId)
            ->where('team_id', $teamId);
    }

    private function validIds(string $organizationId, string $teamId): bool
    {
        return Str::isUuid($organizationId) && Str::isUuid($teamId);
    }
}