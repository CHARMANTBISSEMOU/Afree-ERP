<?php

declare(strict_types=1);

namespace Afree\Hr\Application;

use Afree\Hr\Application\Exceptions\TeamNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Contracts\Services\DepartmentQuery;
use Afree\Hr\Domain\Exceptions\TeamRuleViolation;
use Afree\Hr\Domain\Team;
use Afree\Hr\Domain\TeamRepository;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : le constructeur reçoit le dépôt des équipes et le contrat DepartmentQuery.
 *   Le service vérifie le département en passant par ce contrat, comme le ferait un autre module,
 *   sans lire directement la table des départements.
 * - Orchestration : le service enchaîne les étapes (vérifier, créer, enregistrer) mais laisse
 *   les règles propres à l'équipe à l'entité Team.
 *
 * Cas d'usage des équipes. Aucune logique métier dans le contrôleur : il appellera ce service.
 */
final class TeamService
{
    public function __construct(
        private readonly TeamRepository $teams,
        private readonly DepartmentQuery $departments,
    ) {}

    /**
     * @throws TeamRuleViolation
     * @throws DepartmentNotFound
     * @throws DepartmentDeleted
     * @throws TeamNameAlreadyUsed
     */
    public function create(
        string $organizationId,
        string $departmentId,
        string $name,
        ?string $description = null,
        ?int $leadUserId = null,
    ): Team {
        // L'entité vérifie d'abord ses propres règles (nom, département renseigné).
        $team = Team::create(
            (string) Str::uuid7(),
            $organizationId,
            $departmentId,
            $name,
            $description,
            $leadUserId,
        );

        $this->departments->requireActive($organizationId, $team->departmentId());
        $this->assertNameIsFree($team);

        $this->teams->save($team);

        return $team;
    }

    /**
     * Si $departmentId est renseigné et différent de l'actuel, l'équipe change de département.
     *
     * @throws TeamNotFound
     * @throws TeamRuleViolation
     * @throws DepartmentNotFound
     * @throws DepartmentDeleted
     * @throws TeamNameAlreadyUsed
     */
    public function update(
        string $organizationId,
        string $id,
        string $name,
        ?string $description = null,
        ?int $leadUserId = null,
        ?string $departmentId = null,
    ): Team {
        $team = $this->findOrFail($organizationId, $id);

        if ($departmentId !== null && $departmentId !== $team->departmentId()) {
            $team->moveToDepartment($departmentId);
            $this->departments->requireActive($organizationId, $team->departmentId());
        }

        $team->rename($name);
        $team->describe($description);
        $team->assignLead($leadUserId);

        $this->assertNameIsFree($team);

        $this->teams->save($team);

        return $team;
    }

    /**
     * @throws TeamNotFound
     */
    public function delete(string $organizationId, string $id): void
    {
        $this->teams->remove($this->findOrFail($organizationId, $id));
    }

    private function findOrFail(string $organizationId, string $id): Team
    {
        return $this->teams->find($organizationId, $id)
            ?? throw new TeamNotFound($id);
    }

    private function assertNameIsFree(Team $team): void
    {
        $other = $this->teams->findByNameKey(
            $team->organizationId(),
            $team->departmentId(),
            $team->nameKey(),
            $team->id(),
        );

        if ($other !== null) {
            throw new TeamNameAlreadyUsed($team->name());
        }
    }
}