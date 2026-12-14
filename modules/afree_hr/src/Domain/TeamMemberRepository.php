<?php

declare(strict_types=1);

namespace Afree\Hr\Domain;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Le service dépend de ce contrat, jamais de la base de données.
 *   Les tests utilisent une version en mémoire, et l'application utilisera une version qui lit la table hr_team_members.
 *
 * Accès aux membres des équipes. Chaque appel est limité à une organisation.
 * Un membre est identifié par l'identifiant de son compte utilisateur dans le socle.
 */
interface TeamMemberRepository
{
    public function exists(string $organizationId, string $teamId, int $userId): bool;

    /** $actorUserId est la personne qui fait l'ajout, pour garder une trace (colonne created_by). */
    public function add(string $organizationId, string $teamId, int $userId, ?int $actorUserId = null): void;

    public function remove(string $organizationId, string $teamId, int $userId): void;

    /**
     * Identifiants des membres d'une équipe, du plus petit au plus grand.
     *
     * @return list<int>
     */
    public function userIdsOf(string $organizationId, string $teamId): array;
}