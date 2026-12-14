<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Department;
use Afree\Hr\Infrastructure\Queries\EloquentDepartmentQuery;
use Afree\Hr\Infrastructure\Repositories\EloquentDepartmentRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : la lecture s'appuie sur une vraie base SQLite et nos vraies migrations.
 * - Les départements de test sont enregistrés par le dépôt, puis lus par le contrat DepartmentQuery,
 *   comme le ferait un autre module.
 */
final class EloquentDepartmentQueryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentDepartmentQuery $query;

    private EloquentDepartmentRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->query = new EloquentDepartmentQuery();
        $this->repository = new EloquentDepartmentRepository();
    }

    public function test_find_by_id_returns_a_summary(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes', false, 'Équipe commerciale', 7);

        $summary = $this->query->findById($org, $department->id());

        $this->assertNotNull($summary);
        $this->assertSame($department->id(), $summary->id);
        $this->assertSame('Ventes', $summary->name);
        $this->assertSame('Équipe commerciale', $summary->description);
        $this->assertSame(7, $summary->managerUserId);
        $this->assertFalse($summary->deleted);
    }

    public function test_find_by_id_returns_a_deleted_department_marked_as_deleted(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes', true);

        $summary = $this->query->findById($org, $department->id());

        $this->assertNotNull($summary);
        $this->assertTrue($summary->deleted);
        $this->assertSame('Ventes', $summary->name);
    }

    public function test_find_by_id_returns_null_for_unknown_malformed_or_foreign_ids(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes');

        $this->assertNull($this->query->findById($org, (string) Str::uuid()));
        $this->assertNull($this->query->findById($org, 'pas-un-uuid'));
        $this->assertNull($this->query->findById('pas-un-uuid', $department->id()));
        $this->assertNull($this->query->findById((string) Str::uuid(), $department->id()));
    }

    public function test_exists_is_true_only_for_an_active_department(): void
    {
        $org = (string) Str::uuid();
        $active = $this->saveDepartment($org, 'Ventes');
        $deleted = $this->saveDepartment($org, 'Achats', true);

        $this->assertTrue($this->query->exists($org, $active->id()));
        $this->assertFalse($this->query->exists($org, $deleted->id()));
        $this->assertFalse($this->query->exists($org, (string) Str::uuid()));
        $this->assertFalse($this->query->exists($org, 'pas-un-uuid'));
    }

    public function test_require_active_returns_the_summary(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes');

        $summary = $this->query->requireActive($org, $department->id());

        $this->assertSame($department->id(), $summary->id);
        $this->assertSame('Ventes', $summary->name);
    }

    public function test_require_active_refuses_an_unknown_or_malformed_id(): void
    {
        $org = (string) Str::uuid();

        foreach ([(string) Str::uuid(), 'pas-un-uuid'] as $id) {
            try {
                $this->query->requireActive($org, $id);
                $this->fail("L'exception hr.department_not_found aurait dû être levée.");
            } catch (DepartmentNotFound $e) {
                $this->assertSame($id, $e->departmentId);
                $this->assertSame('hr.department_not_found', $e->getMessage());
            }
        }
    }

    public function test_require_active_refuses_a_deleted_department(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes', true);

        try {
            $this->query->requireActive($org, $department->id());
            $this->fail("L'exception hr.department_deleted aurait dû être levée.");
        } catch (DepartmentDeleted $e) {
            $this->assertSame($department->id(), $e->departmentId);
            $this->assertSame('hr.department_deleted', $e->getMessage());
        }
    }

    public function test_require_active_is_limited_to_the_organization(): void
    {
        $department = $this->saveDepartment((string) Str::uuid(), 'Ventes');

        $this->expectException(DepartmentNotFound::class);

        $this->query->requireActive((string) Str::uuid(), $department->id());
    }

    public function test_list_active_is_sorted_by_name_ignoring_case(): void
    {
        $org = (string) Str::uuid();
        $this->saveDepartment($org, 'Ventes');
        $this->saveDepartment($org, 'achats');
        $this->saveDepartment($org, 'Comptabilité');

        $names = array_map(
            static fn ($summary): string => $summary->name,
            $this->query->listActive($org),
        );

        $this->assertSame(['achats', 'Comptabilité', 'Ventes'], $names);
    }

    public function test_list_active_excludes_deleted_departments_and_other_organizations(): void
    {
        $org = (string) Str::uuid();
        $this->saveDepartment($org, 'Ventes');
        $this->saveDepartment($org, 'Achats', true);
        $this->saveDepartment((string) Str::uuid(), 'Autre organisation');

        $list = $this->query->listActive($org);

        $this->assertCount(1, $list);
        $this->assertSame('Ventes', $list[0]->name);
        $this->assertSame([], $this->query->listActive('pas-un-uuid'));
    }

    private function saveDepartment(
        string $organizationId,
        string $name,
        bool $deleted = false,
        ?string $description = null,
        ?int $managerUserId = null,
    ): Department {
        $department = Department::create((string) Str::uuid7(), $organizationId, $name, $description, $managerUserId);

        if ($deleted) {
            $department->delete(new DateTimeImmutable('2026-12-13 10:00:00'));
        }

        $this->repository->save($department);

        return $department;
    }
}