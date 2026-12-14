<?php

declare(strict_types=1);

namespace Afree\Hr\Application;

use Afree\Hr\Application\Exceptions\TeamMemberAlreadyExists;
use Afree\Hr\Application\Exceptions\TeamMemberNotFound;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\Exceptions\UserNotInOrganization;
use Afree\Hr\Domain\TeamMemberRepository;
use Afree\Hr\Domain\TeamRepository;

/**
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : le constructeur reçoit trois interfaces (équipes, membres, utilisateurs),
 *   ce qui permet de les remplacer par de faux objets dans les tests.
 * - Orchestration : le service enchaîne les vérifications (équipe, utilisateur, doublon) puis enregistre.
 *
 * Cas d'usage des membres d'une équipe. Aucune logique métier dans le contrôleur : il appellera ce service.
 */
final class TeamMemberService
{
    public function __construct(
        private readonly TeamRepository $teams,
        private readonly TeamMemberRepository $members,
        private readonly UserDirectory $users,
    ) {}

    /**
     * @throws TeamNotFound
     * @throws UserNotInOrganization
     * @throws TeamMemberAlreadyExists
     */
    public function add(string $organizationId, string $teamId, int $userId, ?int $actorUserId = null): void
    {
        $this->assertTeamExists($organizationId, $teamId);

        if (! $this->users->isActiveMember($organizationId, $userId)) {
            throw new UserNotInOrganization($userId);
        }

        if ($this->members->exists($organizationId, $teamId, $userId)) {
            throw new TeamMemberAlreadyExists($teamId, $userId);
        }

        $this->members->add($organizationId, $teamId, $userId, $actorUserId);
    }

    /**
     * @throws TeamNotFound
     * @throws TeamMemberNotFound
     */
    public function remove(string $organizationId, string $teamId, int $userId): void
    {
        $this->assertTeamExists($organizationId, $teamId);

        if (! $this->members->exists($organizationId, $teamId, $userId)) {
            throw new TeamMemberNotFound($teamId, $userId);
        }

        $this->members->remove($organizationId, $teamId, $userId);
    }

    /**
     * @return list<int>
     *
     * @throws TeamNotFound
     */
    public function list(string $organizationId, string $teamId): array
    {
        $this->assertTeamExists($organizationId, $teamId);

        return $this->members->userIdsOf($organizationId, $teamId);
    }

    private function assertTeamExists(string $organizationId, string $teamId): void
    {
        if ($this->teams->find($organizationId, $teamId) === null) {
            throw new TeamNotFound($teamId);
        }
    }
}