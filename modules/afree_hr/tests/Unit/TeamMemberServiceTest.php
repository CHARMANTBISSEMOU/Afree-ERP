<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit;

use Afree\Hr\Application\Exceptions\TeamMemberAlreadyExists;
use Afree\Hr\Application\Exceptions\TeamMemberNotFound;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\Exceptions\UserNotInOrganization;
use Afree\Hr\Application\TeamMemberService;
use Afree\Hr\Domain\Team;
use Afree\Hr\Tests\Support\InMemoryTeamMemberRepository;
use Afree\Hr\Tests\Support\InMemoryTeamRepository;
use Afree\Hr\Tests\Support\InMemoryUserDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - setUp() : prépare un service neuf, avec de faux objets, avant chaque test.
 * - Un test de service vérifie l'enchaînement des étapes : équipe, utilisateur, doublon et enregistrement,
 *   sans base de données ni Laravel.
 */
final class TeamMemberServiceTest extends TestCase
{
    private InMemoryTeamRepository $teams;

    private InMemoryTeamMemberRepository $members;

    private InMemoryUserDirectory $users;

    private TeamMemberService $service;

    protected function setUp(): void
    {
        $this->teams = new InMemoryTeamRepository();
        $this->members = new InMemoryTeamMemberRepository();
        $this->users = new InMemoryUserDirectory();

        $this->teams->save(Team::create('t1', 'o1', 'd1', 'Support'));
        $this->teams->save(Team::create('t2', 'o1', 'd1', 'Assistance'));

        foreach ([3, 7, 9] as $userId) {
            $this->users->add('o1', $userId);
        }
        $this->users->add('o2', 50);

        $this->service = new TeamMemberService($this->teams, $this->members, $this->users);
    }

    public function test_add_saves_the_member_and_the_actor(): void
    {
        $this->service->add('o1', 't1', 7, 3);

        $this->assertTrue($this->members->exists('o1', 't1', 7));
        $this->assertSame(3, $this->members->actorOf('t1', 7));
    }

    public function test_add_to_an_unknown_team_is_refused(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->add('o1', 'inconnue', 7);
    }

    public function test_add_to_a_team_of_another_organization_is_refused(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->add('o2', 't1', 50);
    }

    public function test_add_refuses_a_user_who_is_not_a_member_of_the_organization(): void
    {
        try {
            $this->service->add('o1', 't1', 50);
            $this->fail("L'exception hr.user_not_in_organization aurait dû être levée.");
        } catch (UserNotInOrganization $e) {
            $this->assertSame(50, $e->userId);
            $this->assertSame('hr.user_not_in_organization', $e->getMessage());
        }

        $this->assertSame(0, $this->members->count());
    }

    public function test_add_refuses_a_user_who_is_already_in_the_team(): void
    {
        $this->service->add('o1', 't1', 7);

        try {
            $this->service->add('o1', 't1', 7);
            $this->fail("L'exception hr.team_member_exists aurait dû être levée.");
        } catch (TeamMemberAlreadyExists $e) {
            $this->assertSame('hr.team_member_exists', $e->getMessage());
        }

        $this->assertSame(1, $this->members->count());
    }

    public function test_the_same_user_can_be_in_two_teams(): void
    {
        $this->service->add('o1', 't1', 7);
        $this->service->add('o1', 't2', 7);

        $this->assertSame(2, $this->members->count());
    }

    public function test_remove_removes_only_that_member(): void
    {
        $this->service->add('o1', 't1', 7);
        $this->service->add('o1', 't1', 9);
        $this->service->add('o1', 't2', 7);

        $this->service->remove('o1', 't1', 7);

        $this->assertFalse($this->members->exists('o1', 't1', 7));
        $this->assertTrue($this->members->exists('o1', 't1', 9));
        $this->assertTrue($this->members->exists('o1', 't2', 7));
    }

    public function test_remove_of_someone_who_is_not_a_member_is_refused(): void
    {
        try {
            $this->service->remove('o1', 't1', 7);
            $this->fail("L'exception hr.team_member_not_found aurait dû être levée.");
        } catch (TeamMemberNotFound $e) {
            $this->assertSame('hr.team_member_not_found', $e->getMessage());
        }
    }

    public function test_remove_from_an_unknown_team_is_refused(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->remove('o1', 'inconnue', 7);
    }

    public function test_list_returns_the_members_sorted(): void
    {
        $this->service->add('o1', 't1', 9);
        $this->service->add('o1', 't1', 3);
        $this->service->add('o1', 't1', 7);
        $this->service->add('o1', 't2', 3);

        $this->assertSame([3, 7, 9], $this->service->list('o1', 't1'));
        $this->assertSame([3], $this->service->list('o1', 't2'));
    }

    public function test_list_of_an_empty_team_is_empty(): void
    {
        $this->assertSame([], $this->service->list('o1', 't1'));
    }

    public function test_list_of_an_unknown_team_is_refused(): void
    {
        $this->expectException(TeamNotFound::class);

        $this->service->list('o1', 'inconnue');
    }
}