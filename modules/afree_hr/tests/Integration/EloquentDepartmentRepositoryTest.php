<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Hr\Domain\Department;
use Afree\Hr\Infrastructure\Models\DepartmentRecord;
use Afree\Hr\Infrastructure\Repositories\EloquentDepartmentRepository;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : le dépôt travaille avec une vraie base SQLite et nos vraies migrations.
 * - RefreshDatabase : recrée les tables avant chaque test, donc chaque test part d'une base vide.
 */
final class EloquentDepartmentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentDepartmentRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EloquentDepartmentRepository();
    }

    public function test_a_saved_department_can_be_read_back(): void
    {
        $org = (string) Str::uuid();
        $department = Department::create((string) Str::uuid7(), $org, 'Ventes', 'Équipe commerciale', 7);

        $this->repository->save($department);

        $found = $this->repository->find($org, $department->id());
        $this->assertNotNull($found);
        $this->assertSame($department->id(), $found->id());
        $this->assertSame($org, $found->organizationId());
        $this->assertSame('Ventes', $found->name());
        $this->assertSame('Équipe commerciale', $found->description());
        $this->assertSame(7, $found->managerUserId());
        $this->assertFalse($found->isDeleted());
    }

    public function test_an_unknown_or_malformed_id_is_not_found(): void
    {
        $org = (string) Str::uuid();

        $this->assertNull($this->repository->find($org, (string) Str::uuid()));
        $this->assertNull($this->repository->find($org, 'pas-un-uuid'));
        $this->assertNull($this->repository->find('pas-un-uuid', (string) Str::uuid()));
    }

    public function test_a_department_is_invisible_from_another_organization(): void
    {
        $org = (string) Str::uuid();
        $department = Department::create((string) Str::uuid7(), $org, 'Ventes');
        $this->repository->save($department);

        $this->assertNull($this->repository->find((string) Str::uuid(), $department->id()));
    }

    public function test_saving_an_existing_department_updates_the_same_row(): void
    {
        $org = (string) Str::uuid();
        $department = Department::create((string) Str::uuid7(), $org, 'Ventes');
        $this->repository->save($department);

        $department->rename('Commercial');
        $department->assignManager(12);
        $this->repository->save($department);

        $this->assertSame(1, DepartmentRecord::query()->count());
        $found = $this->repository->find($org, $department->id());
        $this->assertSame('Commercial', $found->name());
        $this->assertSame(12, $found->managerUserId());
    }

    public function test_a_deleted_department_is_still_readable_and_marked_deleted(): void
    {
        $org = (string) Str::uuid();
        $department = Department::create((string) Str::uuid7(), $org, 'Ventes');
        $department->delete(new DateTimeImmutable('2026-12-13 10:00:00'));
        $this->repository->save($department);

        $found = $this->repository->find($org, $department->id());

        $this->assertNotNull($found);
        $this->assertTrue($found->isDeleted());
        $this->assertSame('2026-12-13 10:00:00', $found->deletedAt()->format('Y-m-d H:i:s'));
    }

    public function test_name_search_ignores_case_and_accents_of_capital_letters(): void
    {
        $org = (string) Str::uuid();
        $department = Department::create((string) Str::uuid7(), $org, 'ÉQUIPE Centrale');
        $this->repository->save($department);

        $found = $this->repository->findActiveByNameKey($org, 'équipe centrale');

        $this->assertNotNull($found);
        $this->assertSame($department->id(), $found->id());
    }

    public function test_name_search_ignores_deleted_departments_and_the_excluded_one(): void
    {
        $org = (string) Str::uuid();

        $deleted = Department::create((string) Str::uuid7(), $org, 'Ventes');
        $deleted->delete(new DateTimeImmutable('2026-12-13 10:00:00'));
        $this->repository->save($deleted);
        $this->assertNull($this->repository->findActiveByNameKey($org, 'ventes'));

        $active = Department::create((string) Str::uuid7(), $org, 'Achats');
        $this->repository->save($active);
        $this->assertNull($this->repository->findActiveByNameKey($org, 'achats', $active->id()));
        $this->assertNotNull($this->repository->findActiveByNameKey($org, 'achats'));
    }

    public function test_name_search_is_limited_to_the_organization(): void
    {
        $org = (string) Str::uuid();
        $this->repository->save(Department::create((string) Str::uuid7(), $org, 'Ventes'));

        $this->assertNull($this->repository->findActiveByNameKey((string) Str::uuid(), 'ventes'));
    }

    public function test_the_database_refuses_two_active_departments_with_the_same_name(): void
    {
        $org = (string) Str::uuid();
        $this->repository->save(Department::create((string) Str::uuid7(), $org, 'Ventes'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(Department::create((string) Str::uuid7(), $org, 'ventes'));
    }
}