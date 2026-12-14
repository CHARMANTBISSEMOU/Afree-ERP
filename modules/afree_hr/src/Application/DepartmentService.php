<?php

declare(strict_types=1);

namespace Afree\Hr\Application;

use Afree\Hr\Application\Exceptions\DepartmentNameAlreadyUsed;
use Afree\Hr\Contracts\Events\DepartmentCreated;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\DepartmentRepository;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : le constructeur reçoit le dépôt et l'émetteur d'événements
 *   (deux interfaces), ce qui permet de les remplacer dans les tests.
 * - Orchestration : le service enchaîne les étapes (vérifier, créer, enregistrer, publier)
 *   mais laisse les règles propres au département à l'entité Department.
 * - Les erreurs de l'entité (nom vide, trop long) remontent telles quelles.
 *
 * Cas d'usage des départements. Aucune logique métier dans le contrôleur : il appellera ce service.
 */
final class DepartmentService
{
    public function __construct(
        private readonly DepartmentRepository $departments,
        private readonly EventPublisher $events,
    ) {}

    /**
     * @throws \Afree\Hr\Domain\Exceptions\DepartmentRuleViolation
     * @throws DepartmentNameAlreadyUsed
     */
    public function create(
        string $organizationId,
        string $correlationId,
        string $name,
        ?string $description = null,
        ?int $managerUserId = null,
    ): Department {
        $department = Department::create(
            (string) Str::uuid7(),
            $organizationId,
            $name,
            $description,
            $managerUserId,
        );

        $this->assertNameIsFree($department);

        $this->departments->save($department);

        $this->events->publish(new DepartmentCreated(
            $organizationId,
            $correlationId,
            $department->id(),
            $department->name(),
            $department->managerUserId(),
        ));

        return $department;
    }

    /**
     * @throws DepartmentNotFound
     * @throws \Afree\Hr\Domain\Exceptions\DepartmentRuleViolation
     * @throws DepartmentNameAlreadyUsed
     */
    public function update(
        string $organizationId,
        string $id,
        string $name,
        ?string $description = null,
        ?int $managerUserId = null,
    ): Department {
        $department = $this->findOrFail($organizationId, $id);

        $department->rename($name);
        $department->describe($description);
        $department->assignManager($managerUserId);

        $this->assertNameIsFree($department);

        $this->departments->save($department);

        return $department;
    }

    /**
     * Suppression logique : le département reste lisible, mais n'apparaît plus dans les listes de choix.
     *
     * @throws DepartmentNotFound
     * @throws \Afree\Hr\Domain\Exceptions\DepartmentRuleViolation
     */
    public function delete(string $organizationId, string $id, DateTimeImmutable $at): void
    {
        $department = $this->findOrFail($organizationId, $id);

        $department->delete($at);

        $this->departments->save($department);
    }

    private function findOrFail(string $organizationId, string $id): Department
    {
        return $this->departments->find($organizationId, $id)
            ?? throw new DepartmentNotFound($id);
    }

    private function assertNameIsFree(Department $department): void
    {
        $other = $this->departments->findActiveByNameKey(
            $department->organizationId(),
            $department->nameKey(),
            $department->id(),
        );

        if ($other !== null) {
            throw new DepartmentNameAlreadyUsed($department->name());
        }
    }
}