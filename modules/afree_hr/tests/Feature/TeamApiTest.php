<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\DepartmentRepository;
use Afree\Hr\Domain\Team;
use Afree\Hr\Domain\TeamRepository;
use Afree\Hr\Tests\Support\HrApiTestCase;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'API : de vraies requêtes HTTP traversent les routes, les gardes, le contrôleur,
 *   le service et la base SQLite, comme pour les départements.
 * - Chaque endpoint a son cas nominal et ses cas d'erreur, plus 401 (pas connecté),
 *   403 (pas le droit) et l'isolation entre organisations.
 * - Boucle foreach sur plusieurs identifiants : un même contrôle répété pour un identifiant inconnu,
 *   mal formé ou appartenant à une autre organisation.
 */
final class TeamApiTest extends HrApiTestCase
{
    private const BASE = '/api/v1/hr/teams';

    private const ALL = [
        'hr.team.read',
        'hr.team.create',
        'hr.team.update',
        'hr.team.delete',
        'hr.team_member.read',
        'hr.team_member.add',
        'hr.team_member.remove',
    ];

    public function test_a_visitor_who_is_not_signed_in_gets_a_401(): void
    {
        $this->getJson(self::BASE)
            ->assertStatus(401)
            ->assertJsonPath('status', 401)
            ->assertJsonPath('title', 'Authentification requise');
    }

    public function test_an_inactive_module_gets_a_404(): void
    {
        $org = $this->organization(false);

        $this->asMember($org, ['hr.team.read'])->getJson(self::BASE)->assertStatus(404);
    }

    public function test_index_lists_teams_sorted_by_name_and_limited_to_the_organization(): void
    {
        $org = $this->organization();
        $ventes = $this->department($org, 'Ventes');
        $this->team($org, $ventes, 'Support');
        $this->team($org, $ventes, 'achats locaux');
        $this->team($org, $ventes, 'Comptoir');
        $otherOrg = $this->organization();
        $this->team($otherOrg, $this->department($otherOrg, 'Ventes'), 'Autre organisation');

        $response = $this->asMember($org, ['hr.team.read'])->getJson(self::BASE);

        $response->assertOk();
        $this->assertSame(['achats locaux', 'Comptoir', 'Support'], array_column($response->json('data'), 'name'));
    }

    public function test_index_can_be_limited_to_a_department(): void
    {
        $org = $this->organization();
        $ventes = $this->department($org, 'Ventes');
        $achats = $this->department($org, 'Achats');
        $this->team($org, $ventes, 'Support');
        $this->team($org, $achats, 'Fournisseurs');
        $this->asMember($org, ['hr.team.read']);

        $this->assertSame(['Support'], array_column($this->getJson(self::BASE.'?department_id='.$ventes->id())->json('data'), 'name'));
        $this->assertSame(['Fournisseurs'], array_column($this->getJson(self::BASE.'?department_id='.$achats->id())->json('data'), 'name'));
        $this->assertSame([], $this->getJson(self::BASE.'?department_id=pas-un-uuid')->json('data'));
        $this->assertSame([], $this->getJson(self::BASE.'?department_id='.Str::uuid())->json('data'));
    }

    public function test_index_without_the_read_right_is_a_403(): void
    {
        $org = $this->organization();

        $this->asMember($org, [])
            ->getJson(self::BASE)
            ->assertStatus(403)
            ->assertJsonPath('title', 'Accès refusé');
    }

    public function test_show_returns_the_team(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $team = $this->team($org, $department, 'Support', 'Clients', 5);

        $this->asMember($org, ['hr.team.read'])
            ->getJson(self::BASE.'/'.$team->id())
            ->assertOk()
            ->assertJsonPath('data.id', $team->id())
            ->assertJsonPath('data.department_id', $department->id())
            ->assertJsonPath('data.name', 'Support')
            ->assertJsonPath('data.description', 'Clients')
            ->assertJsonPath('data.lead_user_id', 5);
    }

    public function test_show_of_an_unknown_malformed_or_foreign_team_is_a_404(): void
    {
        $org = $this->organization();
        $otherOrg = $this->organization();
        $foreign = $this->team($otherOrg, $this->department($otherOrg, 'Ventes'), 'Autre organisation');
        $this->asMember($org, ['hr.team.read']);

        foreach ([(string) Str::uuid(), 'pas-un-uuid', $foreign->id()] as $id) {
            $this->getJson(self::BASE.'/'.$id)
                ->assertStatus(404)
                ->assertJsonPath('code', 'hr.team_not_found');
        }
    }

    public function test_show_without_the_read_right_is_a_403(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');

        $this->asMember($org, ['hr.team.create'])
            ->getJson(self::BASE.'/'.$team->id())
            ->assertStatus(403);
    }

    public function test_store_creates_the_team(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $leadId = $this->colleague($org);

        $this->asMember($org, ['hr.team.create'])
            ->postJson(self::BASE, [
                'department_id' => $department->id(),
                'name' => 'Support',
                'description' => 'Clients',
                'lead_user_id' => $leadId,
            ])
            ->assertCreated()
            ->assertJsonPath('data.department_id', $department->id())
            ->assertJsonPath('data.name', 'Support')
            ->assertJsonPath('data.description', 'Clients')
            ->assertJsonPath('data.lead_user_id', $leadId);

        $this->assertDatabaseHas('hr_teams', ['name' => 'Support', 'department_id' => $department->id()]);
    }

    public function test_store_without_the_create_right_is_a_403_and_creates_nothing(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.team.read'])
            ->postJson(self::BASE, ['department_id' => $department->id(), 'name' => 'Support'])
            ->assertStatus(403);

        $this->assertDatabaseCount('hr_teams', 0);
    }

    public function test_store_with_invalid_data_is_a_422_with_the_fields_in_error(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $this->asMember($org, ['hr.team.create']);

        $this->postJson(self::BASE, [])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['department_id', 'name']]);

        $this->postJson(self::BASE, ['department_id' => 'pas-un-uuid', 'name' => 'Support'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['department_id']]);

        $this->postJson(self::BASE, ['department_id' => $department->id(), 'name' => str_repeat('a', 151)])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);

        $this->postJson(self::BASE, ['department_id' => $department->id(), 'name' => 'Support', 'lead_user_id' => 'abc'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['lead_user_id']]);

        $this->assertDatabaseCount('hr_teams', 0);
    }

    public function test_store_in_an_unknown_or_foreign_department_is_a_404(): void
    {
        $org = $this->organization();
        $foreign = $this->department($this->organization(), 'Autre organisation');
        $this->asMember($org, ['hr.team.create']);

        foreach ([(string) Str::uuid(), $foreign->id()] as $departmentId) {
            $this->postJson(self::BASE, ['department_id' => $departmentId, 'name' => 'Support'])
                ->assertStatus(404)
                ->assertJsonPath('code', 'hr.department_not_found');
        }

        $this->assertDatabaseCount('hr_teams', 0);
    }

    public function test_store_in_a_deleted_department_is_a_409(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ancien', true);

        $this->asMember($org, ['hr.team.create'])
            ->postJson(self::BASE, ['department_id' => $department->id(), 'name' => 'Support'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.department_deleted');

        $this->assertDatabaseCount('hr_teams', 0);
    }

    public function test_store_refuses_a_name_already_used_in_the_department_with_a_409(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $this->team($org, $department, 'Support');

        $this->asMember($org, ['hr.team.create'])
            ->postJson(self::BASE, ['department_id' => $department->id(), 'name' => 'Support'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.team_name_taken');

        $this->assertDatabaseCount('hr_teams', 1);
    }

    public function test_update_changes_the_team_and_can_move_it_to_another_department(): void
    {
        $org = $this->organization();
        $ventes = $this->department($org, 'Ventes');
        $achats = $this->department($org, 'Achats');
        $team = $this->team($org, $ventes, 'Support');
        $leadId = $this->colleague($org);

        $this->asMember($org, ['hr.team.update'])
            ->putJson(self::BASE.'/'.$team->id(), [
                'department_id' => $achats->id(),
                'name' => 'Assistance',
                'description' => 'Fournisseurs',
                'lead_user_id' => $leadId,
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $team->id())
            ->assertJsonPath('data.department_id', $achats->id())
            ->assertJsonPath('data.name', 'Assistance')
            ->assertJsonPath('data.description', 'Fournisseurs')
            ->assertJsonPath('data.lead_user_id', $leadId);

        $this->assertDatabaseHas('hr_teams', ['id' => $team->id(), 'name' => 'Assistance', 'department_id' => $achats->id()]);
    }

    public function test_update_of_an_unknown_team_is_a_404(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.team.update'])
            ->putJson(self::BASE.'/'.Str::uuid(), ['department_id' => $department->id(), 'name' => 'Support'])
            ->assertStatus(404)
            ->assertJsonPath('code', 'hr.team_not_found');
    }

    public function test_update_refuses_a_name_used_by_another_team_with_a_409(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $this->team($org, $department, 'Support');
        $other = $this->team($org, $department, 'Fournisseurs');

        $this->asMember($org, ['hr.team.update'])
            ->putJson(self::BASE.'/'.$other->id(), ['department_id' => $department->id(), 'name' => 'Support'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.team_name_taken');

        $this->assertDatabaseHas('hr_teams', ['id' => $other->id(), 'name' => 'Fournisseurs']);
    }

    public function test_update_without_the_update_right_is_a_403(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $team = $this->team($org, $department, 'Support');

        $this->asMember($org, ['hr.team.read'])
            ->putJson(self::BASE.'/'.$team->id(), ['department_id' => $department->id(), 'name' => 'Assistance'])
            ->assertStatus(403);

        $this->assertDatabaseHas('hr_teams', ['id' => $team->id(), 'name' => 'Support']);
    }

    public function test_update_with_invalid_data_is_a_422(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $team = $this->team($org, $department, 'Support');
        $this->asMember($org, ['hr.team.update']);

        $this->putJson(self::BASE.'/'.$team->id(), ['department_id' => $department->id(), 'name' => ''])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);

        $this->putJson(self::BASE.'/'.$team->id(), ['name' => 'Assistance'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['department_id']]);
    }

    public function test_a_team_of_another_organization_cannot_be_read_changed_or_deleted(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $otherOrg = $this->organization();
        $foreign = $this->team($otherOrg, $this->department($otherOrg, 'Ventes'), 'Autre organisation');
        $this->asMember($org, self::ALL);

        $this->getJson(self::BASE.'/'.$foreign->id())->assertStatus(404);
        $this->putJson(self::BASE.'/'.$foreign->id(), ['department_id' => $department->id(), 'name' => 'Piratée'])->assertStatus(404);
        $this->deleteJson(self::BASE.'/'.$foreign->id())->assertStatus(404);

        $this->assertDatabaseHas('hr_teams', ['id' => $foreign->id(), 'name' => 'Autre organisation']);
    }

    public function test_destroy_deletes_the_team_for_good(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $this->asMember($org, ['hr.team.read', 'hr.team.delete']);

        $this->deleteJson(self::BASE.'/'.$team->id())->assertNoContent();

        $this->assertDatabaseMissing('hr_teams', ['id' => $team->id()]);
        $this->getJson(self::BASE.'/'.$team->id())->assertStatus(404)->assertJsonPath('code', 'hr.team_not_found');
        $this->assertSame([], $this->getJson(self::BASE)->json('data'));
    }

    public function test_destroy_of_an_unknown_team_is_a_404(): void
    {
        $org = $this->organization();

        $this->asMember($org, ['hr.team.delete'])
            ->deleteJson(self::BASE.'/'.Str::uuid())
            ->assertStatus(404)
            ->assertJsonPath('code', 'hr.team_not_found');
    }

    public function test_destroy_without_the_delete_right_is_a_403(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');

        $this->asMember($org, ['hr.team.read'])
            ->deleteJson(self::BASE.'/'.$team->id())
            ->assertStatus(403);

        $this->assertDatabaseHas('hr_teams', ['id' => $team->id()]);
    }

    public function test_add_a_member_then_list_the_members(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);
        $this->asMember($org, ['hr.team_member.add', 'hr.team_member.read']);

        $this->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $userId])
            ->assertCreated()
            ->assertJsonPath('data.team_id', $team->id())
            ->assertJsonPath('data.user_id', $userId);

        $this->getJson(self::BASE.'/'.$team->id().'/members')
            ->assertOk()
            ->assertExactJson(['data' => [['user_id' => $userId]]]);
    }

    public function test_add_the_same_member_twice_is_a_409(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);
        $this->asMember($org, ['hr.team_member.add']);

        $this->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $userId])->assertCreated();

        $this->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $userId])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.team_member_exists');
    }

    public function test_add_a_user_who_is_not_in_the_organization_is_a_422(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $outsider = $this->colleague($this->organization());

        $this->asMember($org, ['hr.team_member.add', 'hr.team_member.read'])
            ->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $outsider])
            ->assertStatus(422)
            ->assertJsonPath('code', 'hr.user_not_in_organization');

        $this->getJson(self::BASE.'/'.$team->id().'/members')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_add_a_member_with_invalid_data_is_a_422(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $this->asMember($org, ['hr.team_member.add']);

        $this->postJson(self::BASE.'/'.$team->id().'/members', [])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['user_id']]);

        $this->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => 'abc'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['user_id']]);
    }

    public function test_add_a_member_without_the_add_right_is_a_403(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);

        $this->asMember($org, ['hr.team_member.read'])
            ->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $userId])
            ->assertStatus(403);
    }

    public function test_members_of_an_unknown_or_foreign_team_are_a_404(): void
    {
        $org = $this->organization();
        $otherOrg = $this->organization();
        $foreign = $this->team($otherOrg, $this->department($otherOrg, 'Ventes'), 'Autre organisation');
        $userId = $this->colleague($org);
        $this->asMember($org, ['hr.team_member.read', 'hr.team_member.add']);

        foreach ([(string) Str::uuid(), $foreign->id()] as $teamId) {
            $this->getJson(self::BASE.'/'.$teamId.'/members')
                ->assertStatus(404)
                ->assertJsonPath('code', 'hr.team_not_found');

            $this->postJson(self::BASE.'/'.$teamId.'/members', ['user_id' => $userId])
                ->assertStatus(404)
                ->assertJsonPath('code', 'hr.team_not_found');
        }
    }

    public function test_remove_a_member(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);
        $this->asMember($org, ['hr.team_member.add', 'hr.team_member.read', 'hr.team_member.remove']);
        $this->postJson(self::BASE.'/'.$team->id().'/members', ['user_id' => $userId])->assertCreated();

        $this->deleteJson(self::BASE.'/'.$team->id().'/members/'.$userId)->assertNoContent();

        $this->getJson(self::BASE.'/'.$team->id().'/members')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_remove_a_user_who_is_not_a_member_is_a_404(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);

        $this->asMember($org, ['hr.team_member.remove'])
            ->deleteJson(self::BASE.'/'.$team->id().'/members/'.$userId)
            ->assertStatus(404)
            ->assertJsonPath('code', 'hr.team_member_not_found');
    }

    public function test_remove_a_member_without_the_remove_right_is_a_403(): void
    {
        $org = $this->organization();
        $team = $this->team($org, $this->department($org, 'Ventes'), 'Support');
        $userId = $this->colleague($org);

        $this->asMember($org, ['hr.team_member.read'])
            ->deleteJson(self::BASE.'/'.$team->id().'/members/'.$userId)
            ->assertStatus(403);
    }

    /** Crée, dans l'organisation, un autre membre (sans droit particulier) et renvoie son identifiant. */
    private function colleague(string $organizationId): int
    {
        return (int) $this->memberWith($organizationId, [])->getAuthIdentifier();
    }

    private function department(string $organizationId, string $name, bool $deleted = false): Department
    {
        $department = Department::create((string) Str::uuid7(), $organizationId, $name);

        if ($deleted) {
            $department->delete(new DateTimeImmutable('2026-12-14 10:00:00'));
        }

        app(DepartmentRepository::class)->save($department);

        return $department;
    }

    private function team(
        string $organizationId,
        Department $department,
        string $name,
        ?string $description = null,
        ?int $leadUserId = null,
    ): Team {
        $team = Team::create((string) Str::uuid7(), $organizationId, $department->id(), $name, $description, $leadUserId);

        app(TeamRepository::class)->save($team);

        return $team;
    }
}