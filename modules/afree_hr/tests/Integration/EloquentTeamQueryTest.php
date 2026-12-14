<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\Team;
use Afree\Hr\Infrastructure\Queries\EloquentTeamQuery;
use Afree\Hr\Infrastructure\Repositories\EloquentDepartmentRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : la lecture s'appuie sur une vraie base SQLite et nos vraies migrations.
 * - Les équipes de test sont enregistrées par le dépôt, puis lues par le contrat TeamQuery,
 *   comme le ferait un autre module. Chaque équipe a besoin d'un vrai département.
 */
final class EloquentTeamQueryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentTeamQuery $query;

    private EloquentTeamRepository $teams;

    private EloquentDepartmentRepository $departments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->query = new EloquentTeamQuery();
        $this->teams = new EloquentTeamRepository();
        $this->departments = new EloquentDepartmentRepository();
    }

    public function test_find_by_id_returns_a_summary(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes');
        $team = $this->saveTeam($org, $department, 'Support', 'Aide aux clients', 7);

        $summary = $this->query->findById($org, $team->id());

        $this->assertNotNull($summary);
        $this->assertSame($team->id(), $summary->id);
        $this->assertSame($department, $summary->departmentId);
        $this->assertSame('Support', $summary->name);
        $this->assertSame('Aide aux clients', $summary->description);
        $this->assertSame(7, $summary->leadUserId);
    }

    public function test_find_by_id_returns_null_for_unknown_malformed_or_foreign_ids(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes');
        $team = $this->saveTeam($org, $department, 'Support');

        $this->assertNull($this->query->findById($org, (string) Str::uuid()));
        $this->assertNull($this->query->findById($org, 'pas-un-uuid'));
        $this->assertNull($this->query->findById('pas-un-uuid', $team->id()));
        $this->assertNull($this->query->findById((string) Str::uuid(), $team->id()));
    }

    public function test_list_is_sorted_by_name_ignoring_case(): void
    {
        $org = (string) Str::uuid();
        $department = $this->saveDepartment($org, 'Ventes');
        $this->saveTeam($org, $department, 'Support');
        $this->saveTeam($org, $department, 'avant-vente');
        $this->saveTeam($org, $department, 'Grands comptes');

        $this->assertSame(
            ['avant-vente', 'Grands comptes', 'Support'],
            $this->names($this->query->list($org)),
        );
    }

    public function test_list_can_be_limited_to_a_department(): void
    {
        $org = (string) Str::uuid();
        $ventes = $this->saveDepartment($org, 'Ventes');
        $achats = $this->saveDepartment($org, 'Achats');
        $this->saveTeam($org, $ventes, 'Support');
        $this->saveTeam($org, $achats, 'Fournisseurs');

        $this->assertSame(['Support'], $this->names($this->query->list($org, $ventes)));
        $this->assertSame(['Fournisseurs'], $this->names($this->query->list($org, $achats)));
        $this->assertSame(['Fournisseurs', 'Support'], $this->names($this->query->list($org)));
    }

    public function test_list_is_limited_to_the_organization(): void
    {
        $org = (string) Str::uuid();
        $other = (string) Str::uuid();
        $this->saveTeam($org, $this->saveDepartment($org, 'Ventes'), 'Support');
        $this->saveTeam($other, $this->saveDepartment($other, 'Ventes'), 'Autre organisation');

        $this->assertSame(['Support'], $this->names($this->query->list($org)));
    }

    public function test_list_returns_nothing_for_malformed_ids(): void
    {
        $org = (string) Str::uuid();
        $this->saveTeam($org, $this->saveDepartment($org, 'Ventes'), 'Support');

        $this->assertSame([], $this->query->list('pas-un-uuid'));
        $this->assertSame([], $this->query->list($org, 'pas-un-uuid'));
        $this->assertSame([], $this->query->list($org, (string) Str::uuid()));
    }

    /**
     * @param  list<\Afree\Hr\Contracts\Dto\TeamSummary>  $summaries
     * @return list<string>
     */
    private function names(array $summaries): array
    {
        return array_map(static fn ($summary): string => $summary->name, $summaries);
    }

    private function saveDepartment(string $organizationId, string $name): string
    {
        $department = Department::create((string) Str::uuid7(), $organizationId, $name);

        $this->departments->save($department);

        return $department->id();
    }

    private function saveTeam(
        string $organizationId,
        string $departmentId,
        string $name,
        ?string $description = null,
        ?int $leadUserId = null,
    ): Team {
        $team = Team::create((string) Str::uuid7(), $organizationId, $departmentId, $name, $description, $leadUserId);

        $this->teams->save($team);

        return $team;
    }
}