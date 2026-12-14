<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Hr\Infrastructure\Repositories\EloquentTeamMemberRepository;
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
final class EloquentTeamMemberRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentTeamMemberRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EloquentTeamMemberRepository();
    }

    public function test_a_member_can_be_added_and_the_actor_is_kept(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();

        $this->repository->add($org, $team, 7, 3);

        $this->assertTrue($this->repository->exists($org, $team, 7));
        $row = DB::table('hr_team_members')->where('team_id', $team)->first();
        $this->assertSame(3, (int) $row->created_by);
        $this->assertSame($org, $row->organization_id);
    }

    public function test_exists_is_false_for_unknown_malformed_or_foreign_values(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();
        $this->repository->add($org, $team, 7);

        $this->assertFalse($this->repository->exists($org, $team, 8));
        $this->assertFalse($this->repository->exists($org, (string) Str::uuid(), 7));
        $this->assertFalse($this->repository->exists((string) Str::uuid(), $team, 7));
        $this->assertFalse($this->repository->exists($org, 'pas-un-uuid', 7));
        $this->assertFalse($this->repository->exists('pas-un-uuid', $team, 7));
    }

    public function test_the_same_user_can_be_in_two_teams(): void
    {
        $org = (string) Str::uuid();
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();

        $this->repository->add($org, $first, 7);
        $this->repository->add($org, $second, 7);

        $this->assertTrue($this->repository->exists($org, $first, 7));
        $this->assertTrue($this->repository->exists($org, $second, 7));
    }

    public function test_the_database_refuses_the_same_user_twice_in_a_team(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();
        $this->repository->add($org, $team, 7);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->add($org, $team, 7);
    }

    public function test_remove_deletes_only_the_targeted_member(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();
        $other = (string) Str::uuid();
        $this->repository->add($org, $team, 7);
        $this->repository->add($org, $team, 9);
        $this->repository->add($org, $other, 7);

        $this->repository->remove($org, $team, 7);

        $this->assertFalse($this->repository->exists($org, $team, 7));
        $this->assertTrue($this->repository->exists($org, $team, 9));
        $this->assertTrue($this->repository->exists($org, $other, 7));
    }

    public function test_remove_is_limited_to_the_organization(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();
        $this->repository->add($org, $team, 7);

        $this->repository->remove((string) Str::uuid(), $team, 7);
        $this->repository->remove('pas-un-uuid', $team, 7);

        $this->assertTrue($this->repository->exists($org, $team, 7));
    }

    public function test_user_ids_are_sorted_and_limited_to_the_team_and_organization(): void
    {
        $org = (string) Str::uuid();
        $team = (string) Str::uuid();
        $this->repository->add($org, $team, 9);
        $this->repository->add($org, $team, 3);
        $this->repository->add($org, $team, 7);
        $this->repository->add($org, (string) Str::uuid(), 5);
        $this->repository->add((string) Str::uuid(), $team, 6);

        $this->assertSame([3, 7, 9], $this->repository->userIdsOf($org, $team));
    }

    public function test_user_ids_of_an_unknown_or_malformed_team_is_empty(): void
    {
        $org = (string) Str::uuid();

        $this->assertSame([], $this->repository->userIdsOf($org, (string) Str::uuid()));
        $this->assertSame([], $this->repository->userIdsOf($org, 'pas-un-uuid'));
        $this->assertSame([], $this->repository->userIdsOf('pas-un-uuid', (string) Str::uuid()));
    }
}