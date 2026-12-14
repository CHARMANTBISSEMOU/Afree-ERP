<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit;

use Afree\Hr\Application\DepartmentService;
use Afree\Hr\Application\Exceptions\DepartmentNameAlreadyUsed;
use Afree\Hr\Contracts\Events\DepartmentCreated;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Exceptions\DepartmentRuleViolation;
use Afree\Hr\Tests\Support\InMemoryDepartmentRepository;
use Afree\Hr\Tests\Support\RecordingEventPublisher;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - setUp() : prépare un service neuf, avec de faux objets, avant chaque test.
 * - Un test de service vérifie l'enchaînement des étapes : règles, unicité du nom,
 *   enregistrement et événements, sans base de données ni Laravel.
 */
final class DepartmentServiceTest extends TestCase
{
    private InMemoryDepartmentRepository $repository;

    private RecordingEventPublisher $events;

    private DepartmentService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryDepartmentRepository();
        $this->events = new RecordingEventPublisher();
        $this->service = new DepartmentService($this->repository, $this->events);
    }

    public function test_create_saves_the_department_and_publishes_an_event(): void
    {
        $department = $this->service->create('o1', 'c1', '  Ventes  ', 'Équipe commerciale', 7);

        $this->assertSame('Ventes', $department->name());

        $saved = $this->repository->find('o1', $department->id());
        $this->assertNotNull($saved);
        $this->assertSame('Ventes', $saved->name());
        $this->assertSame('Équipe commerciale', $saved->description());
        $this->assertSame(7, $saved->managerUserId());

        $this->assertCount(1, $this->events->published);
        $event = $this->events->published[0];
        $this->assertInstanceOf(DepartmentCreated::class, $event);
        $this->assertSame('o1', $event->organizationId);
        $this->assertSame('c1', $event->correlationId);
        $this->assertSame($department->id(), $event->departmentId);
        $this->assertSame('Ventes', $event->departmentName);
        $this->assertSame(7, $event->managerUserId);
    }

    public function test_create_with_an_invalid_name_saves_nothing_and_publishes_nothing(): void
    {
        try {
            $this->service->create('o1', 'c1', '   ');
            $this->fail("L'exception hr.department_name_required aurait dû être levée.");
        } catch (DepartmentRuleViolation $e) {
            $this->assertSame('hr.department_name_required', $e->errorCode());
        }

        $this->assertSame(0, $this->repository->count());
        $this->assertSame([], $this->events->published);
    }

    public function test_name_must_be_unique_in_the_organization_ignoring_case(): void
    {
        $this->service->create('o1', 'c1', 'Ventes');

        try {
            $this->service->create('o1', 'c2', ' ventes ');
            $this->fail("L'exception hr.department_name_taken aurait dû être levée.");
        } catch (DepartmentNameAlreadyUsed $e) {
            $this->assertSame('hr.department_name_taken', $e->getMessage());
        }

        $this->assertSame(1, $this->repository->count());
        $this->assertCount(1, $this->events->published);
    }

    public function test_same_name_is_allowed_in_another_organization(): void
    {
        $this->service->create('o1', 'c1', 'Ventes');
        $this->service->create('o2', 'c2', 'Ventes');

        $this->assertSame(2, $this->repository->count());
        $this->assertCount(2, $this->events->published);
    }

    public function test_update_changes_the_fields(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');

        $this->service->update('o1', $department->id(), ' Commercial ', 'Clients et prospects', 12);

        $saved = $this->repository->find('o1', $department->id());
        $this->assertSame('Commercial', $saved->name());
        $this->assertSame('Clients et prospects', $saved->description());
        $this->assertSame(12, $saved->managerUserId());
    }

    public function test_update_can_change_only_the_case_of_its_own_name(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');

        $this->service->update('o1', $department->id(), 'VENTES');

        $this->assertSame('VENTES', $this->repository->find('o1', $department->id())->name());
    }

    public function test_update_refuses_a_name_used_by_another_department_and_keeps_the_old_one(): void
    {
        $this->service->create('o1', 'c1', 'Ventes');
        $other = $this->service->create('o1', 'c2', 'Achats');

        try {
            $this->service->update('o1', $other->id(), 'ventes');
            $this->fail("L'exception hr.department_name_taken aurait dû être levée.");
        } catch (DepartmentNameAlreadyUsed $e) {
            $this->assertSame('hr.department_name_taken', $e->getMessage());
        }

        $this->assertSame('Achats', $this->repository->find('o1', $other->id())->name());
    }

    public function test_update_of_an_unknown_department_is_not_found(): void
    {
        $this->expectException(DepartmentNotFound::class);

        $this->service->update('o1', 'inconnu', 'Ventes');
    }

    public function test_update_of_a_department_of_another_organization_is_not_found(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');

        $this->expectException(DepartmentNotFound::class);

        $this->service->update('o2', $department->id(), 'Commercial');
    }

    public function test_delete_is_logical_and_the_department_stays_readable(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');
        $at = new DateTimeImmutable('2026-12-13 10:00:00');

        $this->service->delete('o1', $department->id(), $at);

        $saved = $this->repository->find('o1', $department->id());
        $this->assertNotNull($saved);
        $this->assertTrue($saved->isDeleted());
        $this->assertSame('Ventes', $saved->name());
    }

    public function test_the_name_of_a_deleted_department_can_be_reused(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');
        $this->service->delete('o1', $department->id(), new DateTimeImmutable('2026-12-13 10:00:00'));

        $new = $this->service->create('o1', 'c2', 'ventes');

        $this->assertNotSame($department->id(), $new->id());
        $this->assertSame(2, $this->repository->count());
    }

    public function test_delete_twice_is_refused(): void
    {
        $department = $this->service->create('o1', 'c1', 'Ventes');
        $at = new DateTimeImmutable('2026-12-13 10:00:00');
        $this->service->delete('o1', $department->id(), $at);

        try {
            $this->service->delete('o1', $department->id(), $at);
            $this->fail("L'exception hr.department_already_deleted aurait dû être levée.");
        } catch (DepartmentRuleViolation $e) {
            $this->assertSame('hr.department_already_deleted', $e->errorCode());
        }
    }

    public function test_delete_of_an_unknown_department_is_not_found(): void
    {
        $this->expectException(DepartmentNotFound::class);

        $this->service->delete('o1', 'inconnu', new DateTimeImmutable('2026-12-13 10:00:00'));
    }
}