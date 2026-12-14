<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Contracts\Events\DepartmentCreated;
use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\DepartmentRepository;
use Afree\Hr\Tests\Support\HrApiTestCase;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'API : de vraies requêtes HTTP (getJson, postJson...) traversent les routes, les gardes,
 *   le contrôleur, le service et la base SQLite.
 * - assertJsonPath : vérifie un champ précis de la réponse JSON.
 * - Chaque endpoint a son cas nominal et ses cas d'erreur, plus 401 (pas connecté),
 *   403 (pas le droit) et l'isolation entre organisations.
 */
final class DepartmentApiTest extends HrApiTestCase
{
    private const BASE = '/api/v1/hr/departments';

    private const ALL = ['hr.department.read', 'hr.department.create', 'hr.department.update', 'hr.department.delete'];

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

        $this->asMember($org, ['hr.department.read'])->getJson(self::BASE)->assertStatus(404);
    }

    public function test_a_member_without_module_access_is_refused(): void
    {
        $org = $this->organization();

        $response = $this->asMember($org, ['hr.department.read'], false)->getJson(self::BASE);

        $this->assertContains($response->getStatusCode(), [403, 404]);
    }

    public function test_index_lists_active_departments_sorted_by_name(): void
    {
        $org = $this->organization();
        $this->department($org, 'Ventes');
        $this->department($org, 'achats');
        $this->department($org, 'Comptabilité');
        $this->department($org, 'Ancien', true);
        $this->department($this->organization(), 'Autre organisation');

        $response = $this->asMember($org, ['hr.department.read'])->getJson(self::BASE);

        $response->assertOk();
        $this->assertSame(['achats', 'Comptabilité', 'Ventes'], array_column($response->json('data'), 'name'));
    }

    public function test_index_without_the_read_right_is_a_403(): void
    {
        $org = $this->organization();

        $this->asMember($org, [])
            ->getJson(self::BASE)
            ->assertStatus(403)
            ->assertJsonPath('title', 'Accès refusé');
    }

    public function test_show_returns_the_department(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.read'])
            ->getJson(self::BASE.'/'.$department->id())
            ->assertOk()
            ->assertJsonPath('data.id', $department->id())
            ->assertJsonPath('data.name', 'Ventes')
            ->assertJsonPath('data.deleted', false);
    }

    public function test_show_returns_a_deleted_department_marked_as_deleted(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes', true);

        $this->asMember($org, ['hr.department.read'])
            ->getJson(self::BASE.'/'.$department->id())
            ->assertOk()
            ->assertJsonPath('data.name', 'Ventes')
            ->assertJsonPath('data.deleted', true);
    }

    public function test_show_of_an_unknown_malformed_or_foreign_department_is_a_404(): void
    {
        $org = $this->organization();
        $foreign = $this->department($this->organization(), 'Autre organisation');
        $this->asMember($org, ['hr.department.read']);

        foreach ([(string) Str::uuid(), 'pas-un-uuid', $foreign->id()] as $id) {
            $this->getJson(self::BASE.'/'.$id)
                ->assertStatus(404)
                ->assertJsonPath('code', 'hr.department_not_found');
        }
    }

    public function test_store_creates_the_department_and_publishes_an_event(): void
    {
        Event::fake([DepartmentCreated::class]);
        $org = $this->organization();

        $this->asMember($org, ['hr.department.create'])
            ->postJson(self::BASE, ['name' => '  Ventes ', 'description' => 'Équipe commerciale', 'manager_user_id' => 7])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Ventes')
            ->assertJsonPath('data.description', 'Équipe commerciale')
            ->assertJsonPath('data.manager_user_id', 7)
            ->assertJsonPath('data.deleted', false);

        $this->assertDatabaseHas('hr_departments', ['organization_id' => $org, 'name' => 'Ventes', 'manager_user_id' => 7]);
        Event::assertDispatched(
            DepartmentCreated::class,
            static fn (DepartmentCreated $event): bool => $event->organizationId === $org && $event->departmentName === 'Ventes',
        );
    }

    public function test_store_without_the_create_right_is_a_403_and_creates_nothing(): void
    {
        $org = $this->organization();

        $this->asMember($org, ['hr.department.read'])
            ->postJson(self::BASE, ['name' => 'Ventes'])
            ->assertStatus(403);

        $this->assertDatabaseCount('hr_departments', 0);
    }

    public function test_store_with_invalid_data_is_a_422_with_the_fields_in_error(): void
    {
        $org = $this->organization();
        $this->asMember($org, ['hr.department.create']);

        $this->postJson(self::BASE, [])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);

        $this->postJson(self::BASE, ['name' => str_repeat('a', 151)])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);

        $this->postJson(self::BASE, ['name' => 'Ventes', 'manager_user_id' => 'abc'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['manager_user_id']]);

        $this->assertDatabaseCount('hr_departments', 0);
    }

    public function test_store_refuses_a_name_already_used_ignoring_case_with_a_409(): void
    {
        $org = $this->organization();
        $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.create'])
            ->postJson(self::BASE, ['name' => ' ventes '])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.department_name_taken');

        $this->assertDatabaseCount('hr_departments', 1);
    }

    public function test_store_allows_the_same_name_in_another_organization(): void
    {
        $this->department($this->organization(), 'Ventes');
        $org = $this->organization();

        $this->asMember($org, ['hr.department.create'])
            ->postJson(self::BASE, ['name' => 'Ventes'])
            ->assertCreated();
    }

    public function test_update_changes_the_department(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.update'])
            ->putJson(self::BASE.'/'.$department->id(), ['name' => ' Commercial ', 'description' => 'Clients', 'manager_user_id' => 12])
            ->assertOk()
            ->assertJsonPath('data.name', 'Commercial')
            ->assertJsonPath('data.description', 'Clients')
            ->assertJsonPath('data.manager_user_id', 12);

        $this->assertDatabaseHas('hr_departments', ['id' => $department->id(), 'name' => 'Commercial']);
    }

    public function test_update_of_an_unknown_department_is_a_404(): void
    {
        $org = $this->organization();

        $this->asMember($org, ['hr.department.update'])
            ->putJson(self::BASE.'/'.Str::uuid(), ['name' => 'Ventes'])
            ->assertStatus(404)
            ->assertJsonPath('code', 'hr.department_not_found');
    }

    public function test_update_refuses_a_name_used_by_another_department_with_a_409(): void
    {
        $org = $this->organization();
        $this->department($org, 'Ventes');
        $other = $this->department($org, 'Achats');

        $this->asMember($org, ['hr.department.update'])
            ->putJson(self::BASE.'/'.$other->id(), ['name' => 'ventes'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.department_name_taken');

        $this->assertDatabaseHas('hr_departments', ['id' => $other->id(), 'name' => 'Achats']);
    }

    public function test_update_without_the_update_right_is_a_403(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.read'])
            ->putJson(self::BASE.'/'.$department->id(), ['name' => 'Commercial'])
            ->assertStatus(403);

        $this->assertDatabaseHas('hr_departments', ['id' => $department->id(), 'name' => 'Ventes']);
    }

    public function test_update_with_invalid_data_is_a_422(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.update'])
            ->putJson(self::BASE.'/'.$department->id(), ['name' => ''])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);
    }

    public function test_a_department_of_another_organization_cannot_be_changed(): void
    {
        $org = $this->organization();
        $foreign = $this->department($this->organization(), 'Autre organisation');
        $this->asMember($org, self::ALL);

        $this->putJson(self::BASE.'/'.$foreign->id(), ['name' => 'Piraté'])->assertStatus(404);
        $this->deleteJson(self::BASE.'/'.$foreign->id())->assertStatus(404);

        $this->assertDatabaseHas('hr_departments', ['id' => $foreign->id(), 'name' => 'Autre organisation', 'deleted_at' => null]);
    }

    public function test_destroy_deletes_logically_and_the_department_stays_readable(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $this->asMember($org, ['hr.department.read', 'hr.department.delete']);

        $this->deleteJson(self::BASE.'/'.$department->id())->assertNoContent();

        $this->assertDatabaseHas('hr_departments', ['id' => $department->id(), 'name' => 'Ventes']);
        $this->assertNotNull(\DB::table('hr_departments')->where('id', $department->id())->value('deleted_at'));
        $this->getJson(self::BASE.'/'.$department->id())->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertSame([], $this->getJson(self::BASE)->json('data'));
    }

    public function test_destroy_twice_is_a_409(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');
        $this->asMember($org, ['hr.department.delete']);

        $this->deleteJson(self::BASE.'/'.$department->id())->assertNoContent();

        $this->deleteJson(self::BASE.'/'.$department->id())
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.department_already_deleted');
    }

    public function test_destroy_of_an_unknown_department_is_a_404(): void
    {
        $org = $this->organization();

        $this->asMember($org, ['hr.department.delete'])
            ->deleteJson(self::BASE.'/'.Str::uuid())
            ->assertStatus(404)
            ->assertJsonPath('code', 'hr.department_not_found');
    }

    public function test_destroy_without_the_delete_right_is_a_403(): void
    {
        $org = $this->organization();
        $department = $this->department($org, 'Ventes');

        $this->asMember($org, ['hr.department.read'])
            ->deleteJson(self::BASE.'/'.$department->id())
            ->assertStatus(403);

        $this->assertDatabaseHas('hr_departments', ['id' => $department->id(), 'deleted_at' => null]);
    }

    public function test_the_name_of_a_deleted_department_can_be_reused(): void
    {
        $org = $this->organization();
        $this->department($org, 'Ventes', true);

        $this->asMember($org, ['hr.department.create', 'hr.department.read'])
            ->postJson(self::BASE, ['name' => 'ventes'])
            ->assertCreated();

        $this->assertSame(['ventes'], array_column($this->getJson(self::BASE)->json('data'), 'name'));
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
}