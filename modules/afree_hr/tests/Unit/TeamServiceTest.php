<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit;

use Afree\Hr\Application\Exceptions\TeamNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\TeamService;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Exceptions\TeamRuleViolation;
use Afree\Hr\Tests\Support\InMemoryDepartmentQuery;
use Afree\Hr\Tests\Support\InMemoryTeamRepository;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - setUp() : prépare un service neuf, avec de faux objets, avant chaque test.
 * - Un test de service vérifie l'enchaînement des étapes : règles, vérification du département
 *   par le contrat DepartmentQuery, unicité du nom et enregistrement, sans base de données ni Laravel.
 */
final class TeamServiceTest extends TestCase
{
    private InMemoryTeamRepository $repository;

    private InMemoryDepartmentQuery $departments;

    private TeamService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryTeamRepository();
        $this->departments = new InMemoryDepartmentQuery();
        $this->departments->add('o1', 'd1', 'Ventes');
        $this->departments->add('o1', 'd2', 'Achats');
        $this->departments->add('o1', 'd3', 'Ancien département', true);
        $this->departments->add('o2', 'd9', 'Autre organisation');

        $this->service = new TeamService($this->repository, $this->departments);
    }

    public function test_create_saves_the_team_with_a_trimmed_name(): void
    {
        $team = $this->service->create('o1', 'd1', '  Support  ', 'Aide aux clients', 7);

        $this->assertSame('Support', $team->name());

        $saved = $this->repository->find('o1', $team->id());
        $this->assertNotNull($saved);
        $this->assertSame('d1', $saved->departmentId());
        $this->assertSame('Support', $saved->name());
        $this->assertSame('Aide aux clients', $saved->description());
        $this->assertSame(7, $saved->leadUserId());
    }

    public function test_create_with_an_invalid_name_saves_nothing(): void
    {
        $this->assertViolation('hr.team_name_required', fn () => $this->service->create('o1', 'd1', '   '));

        $this->assertSame(0, $this->repository->count());
    }

    public function test_create_requires_a_department(): void
    {
        $this->assertViolation('hr.team_department_required', fn () => $this->service->create('o1', '', 'Support'));

        $this->assertSame(0, $this->repository->count());
    }

    public function test_create_in_an_unknown_department_is_refused(): void
    {
        $this->expectException(DepartmentNotFound::class);

        $this->service->create('o1', 'inconnu', 'Support');
    }

    public function test_create_in_a_deleted_department_is_refused(): void
    {
        try {
            $this->service->create('o1', 'd3', 'Support');
            $this->fail("L'exception hr.department_deleted aurait dû être levée.");
        } catch (DepartmentDeleted $e) {
            $this->assertSame('hr.department_deleted', $e->getMessage());
        }

        $this->assertSame(0, $this->repository->count());
    }

    public function test_create_in_a_department_of_another_organization_is_refused(): void
    {
        $this->expectException(DepartmentNotFound::class);

        $this->service->create('o1', 'd9', 'Support');
    }

    public function test_name_must_be_unique_in_the_department_ignoring_case(): void
    {
        $this->service->create('o1', 'd1', 'Support');

        try {
            $this->service->create('o1', 'd1', ' support ');
            $this->fail("L'exception hr.team_name_taken aurait dû être levée.");
        } catch (TeamNameAlreadyUsed $e) {
            $this->assertSame('hr.team_name_taken', $e->getMessage());
        }

        $this->assertSame(1, $this->repository->count());
    }

    public function test_same_name_is_allowed_in_another_department(): void
    {
        $this->service->create('o1', 'd1', 'Support');
        $this->service->create('o1', 'd2', 'Support');

        $this->assertSame(2, $this->repository->count());
    }

    public function test_update_changes_the_fields(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        $this->service->update('o1', $team->id(), ' Assistance ', 'Aide aux clients', 12);

        $saved = $this->repository->find('o1', $team->id());
        $this->assertSame('Assistance', $saved->name());
        $this->assertSame('Aide aux clients', $saved->description());
        $this->assertSame(12, $saved->leadUserId());
        $this->assertSame('d1', $saved->departmentId());
    }

    public function test_update_can_move_the_team_to_another_active_department(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        $this->service->update('o1', $team->id(), 'Support', null, null, 'd2');

        $this->assertSame('d2', $this->repository->find('o1', $team->id())->departmentId());
    }

    public function test_update_refuses_a_move_to_a_deleted_department_and_keeps_the_old_one(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        try {
            $this->service->update('o1', $team->id(), 'Support', null, null, 'd3');
            $this->fail("L'exception hr.department_deleted aurait dû être levée.");
        } catch (DepartmentDeleted $e) {
            $this->assertSame('hr.department_deleted', $e->getMessage());
        }

        $this->assertSame('d1', $this->repository->find('o1', $team->id())->departmentId());
    }

    public function test_update_refuses_a_move_when_the_name_is_taken_in_the_target_department(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');
        $this->service->create('o1', 'd2', 'support');

        try {
            $this->service->update('o1', $team->id(), 'Support', null, null, 'd2');
            $this->fail("L'exception hr.team_name_taken aurait dû être levée.");
        } catch (TeamNameAlreadyUsed $e) {
            $this->assertSame('hr.team_name_taken', $e->getMessage());
        }

        $this->assertSame('d1', $this->repository->find('o1', $team->id())->departmentId());
    }

    public function test_update_can_change_only_the_case_of_its_own_name(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        $this->service->update('o1', $team->id(), 'SUPPORT');

        $this->assertSame('SUPPORT', $this->repository->find('o1', $team->id())->name());
    }

    public function test_update_of_an_unknown_team_is_not_found(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->update('o1', 'inconnue', 'Support');
    }

    public function test_update_of_a_team_of_another_organization_is_not_found(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        $this->expectException(TeamNotFound::class);

        $this->service->update('o2', $team->id(), 'Assistance');
    }

    public function test_delete_removes_the_team(): void
    {
        $team = $this->service->create('o1', 'd1', 'Support');

        $this->service->delete('o1', $team->id());

        $this->assertNull($this->repository->find('o1', $team->id()));
        $this->assertSame(0, $this->repository->count());
    }

    public function test_delete_of_an_unknown_team_is_not_found(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->delete('o1', 'inconnue');
    }

    private function assertViolation(string $expectedCode, callable $action): void
    {
        try {
            $action();
        } catch (TeamRuleViolation $e) {
            $this->assertSame($expectedCode, $e->errorCode());

            return;
        }

        $this->fail("L'exception {$expectedCode} aurait dû être levée.");
    }
}