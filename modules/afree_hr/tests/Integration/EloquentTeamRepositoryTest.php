<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Hr\Domain\Team;
use Afree\Hr\Infrastructure\Models\TeamRecord;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : le dépôt travaille avec une vraie base SQLite et nos vraies migrations.
 * - RefreshDatabase : recrée les tables avant chaque test, donc chaque test part d'une base vide.
 */
final class EloquentTeamRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentTeamRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EloquentTeamRepository();
    }

    public function test_a_saved_team_can_be_read_back(): void
    {
        $org = (string) Str::uuid();
        $department = (string) Str::uuid();
        $team = Team::create((string) Str::uuid7(), $org, $department, 'Support', 'Aide aux clients', 7);

        $this->repository->save($team);

        $found = $this->repository->find($org, $team->id());
        $this->assertNotNull($found);
        $this->assertSame($team->id(), $found->id());
        $this->assertSame($org, $found->organizationId());
        $this->assertSame($department, $found->departmentId());
        $this->assertSame('Support', $found->name());
        $this->assertSame('Aide aux clients', $found->description());
        $this->assertSame(7, $found->leadUserId());
    }

    public function test_an_unknown_or_malformed_id_is_not_found(): void
    {
        $org = (string) Str::uuid();

        $this->assertNull($this->repository->find($org, (string) Str::uuid()));
        $this->assertNull($this->repository->find($org, 'pas-un-uuid'));
        $this->assertNull($this->repository->find('pas-un-uuid', (string) Str::uuid()));
    }

    public function test_a_team_is_invisible_from_another_organization(): void
    {
        $org = (string) Str::uuid();
        $team = Team::create((string) Str::uuid7(), $org, (string) Str::uuid(), 'Support');
        $this->repository->save($team);

        $this->assertNull($this->repository->find((string) Str::uuid(), $team->id()));
    }

    public function test_saving_an_existing_team_updates_the_same_row(): void
    {
        $org = (string) Str::uuid();
        $other = (string) Str::uuid();
        $team = Team::create((string) Str::uuid7(), $org, (string) Str::uuid(), 'Support');
        $this->repository->save($team);

        $team->rename('Assistance');
        $team->assignLead(12);
        $team->moveToDepartment($other);
        $this->repository->save($team);

        $this->assertSame(1, TeamRecord::query()->count());
        $found = $this->repository->find($org, $team->id());
        $this->assertSame('Assistance', $found->name());
        $this->assertSame(12, $found->leadUserId());
        $this->assertSame($other, $found->departmentId());
    }

    public function test_name_search_ignores_case_and_is_limited_to_the_department(): void
    {
        $org = (string) Str::uuid();
        $department = (string) Str::uuid();
        $team = Team::create((string) Str::uuid7(), $org, $department, 'ÉQUIPE Centrale');
        $this->repository->save($team);

        $found = $this->repository->findByNameKey($org, $department, 'équipe centrale');

        $this->assertNotNull($found);
        $this->assertSame($team->id(), $found->id());
        $this->assertNull($this->repository->findByNameKey($org, (string) Str::uuid(), 'équipe centrale'));
        $this->assertNull($this->repository->findByNameKey($org, 'pas-un-uuid', 'équipe centrale'));
    }

    public function test_name_search_ignores_the_excluded_team_and_other_organizations(): void
    {
        $org = (string) Str::uuid();
        $department = (string) Str::uuid();
        $team = Team::create((string) Str::uuid7(), $org, $department, 'Support');
        $this->repository->save($team);

        $this->assertNull($this->repository->findByNameKey($org, $department, 'support', $team->id()));
        $this->assertNotNull($this->repository->findByNameKey($org, $department, 'support'));
        $this->assertNull($this->repository->findByNameKey((string) Str::uuid(), $department, 'support'));
    }

    public function test_the_database_refuses_two_teams_with_the_same_name_in_a_department(): void
    {
        $org = (string) Str::uuid();
        $department = (string) Str::uuid();
        $this->repository->save(Team::create((string) Str::uuid7(), $org, $department, 'Support'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(Team::create((string) Str::uuid7(), $org, $department, 'support'));
    }

    public function test_the_database_allows_the_same_name_in_two_departments(): void
    {
        $org = (string) Str::uuid();
        $this->repository->save(Team::create((string) Str::uuid7(), $org, (string) Str::uuid(), 'Support'));
        $this->repository->save(Team::create((string) Str::uuid7(), $org, (string) Str::uuid(), 'Support'));

        $this->assertSame(2, TeamRecord::query()->count());
    }

    public function test_remove_deletes_the_team_and_its_memberships_only(): void
    {
        $org = (string) Str::uuid();
        $department = (string) Str::uuid();
        $removed = Team::create((string) Str::uuid7(), $org, $department, 'Support');
        $kept = Team::create((string) Str::uuid7(), $org, $department, 'Achats');
        $this->repository->save($removed);
        $this->repository->save($kept);

        $this->addMember($org, $removed->id(), 7);
        $this->addMember($org, $removed->id(), 8);
        $this->addMember($org, $kept->id(), 7);

        $this->repository->remove($removed);

        $this->assertNull($this->repository->find($org, $removed->id()));
        $this->assertNotNull($this->repository->find($org, $kept->id()));
        $this->assertSame(0, DB::table('hr_team_members')->where('team_id', $removed->id())->count());
        $this->assertSame(1, DB::table('hr_team_members')->where('team_id', $kept->id())->count());
    }

    private function addMember(string $organizationId, string $teamId, int $userId): void
    {
        DB::table('hr_team_members')->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => $organizationId,
            'team_id' => $teamId,
            'user_id' => $userId,
        ]);
    }
}