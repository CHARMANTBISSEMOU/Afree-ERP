<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);
        DB::table('base_module_installations')->upsert(
            [['organization_id' => $id, 'module_id' => 'afree_hr', 'state' => 'active', 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at'],
        );

        return $id;
    }

    /** @param list<string> $permissions */
    private function memberWith(string $organizationId, array $permissions = []): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $organizationId]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'role_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        $permissions[] = ModuleLifecycle::permission('afree_hr');
        foreach (array_unique($permissions) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId]);
        }

        return $user;
    }

    private function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }

    public function test_check_in_then_check_out_through_the_api(): void
    {
        $org = $this->organization();
        $employee = (string) Str::uuid();
        $this->actAs($this->memberWith($org), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $employee])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open');

        $this->postJson('/api/v1/hr/attendance/check-out', ['employee_id' => $employee])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
    }

    public function test_second_check_in_returns_409_with_the_error_code(): void
    {
        $org = $this->organization();
        $employee = (string) Str::uuid();
        $this->actAs($this->memberWith($org), $org);
        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $employee])->assertCreated();

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $employee])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.attendance.already_checked_in');
    }

    public function test_check_out_without_check_in_returns_409(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org), $org);

        $this->postJson('/api/v1/hr/attendance/check-out', ['employee_id' => (string) Str::uuid()])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.attendance.not_checked_in');
    }

    public function test_employee_id_must_be_a_uuid(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => 'EMP-001'])->assertUnprocessable();
    }

    public function test_declared_but_unassigned_permission_is_refused(): void
    {
        $org = $this->organization();
        DB::table('base_permissions')->insertOrIgnore(['code' => 'hr.attendance.write']);
        $this->actAs($this->memberWith($org), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_assigned_permission_is_accepted(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, ['hr.attendance.write']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => (string) Str::uuid()])->assertCreated();
    }

    public function test_anonymous_request_is_refused(): void
    {
        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => (string) Str::uuid()])->assertUnauthorized();
    }

    public function test_the_same_employee_id_in_another_organization_is_independent(): void
    {
        $employee = (string) Str::uuid();
        $orgA = $this->organization();
        $orgB = $this->organization();

        $this->actAs($this->memberWith($orgA), $orgA)
            ->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $employee])->assertCreated();
        $this->actAs($this->memberWith($orgB), $orgB)
            ->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $employee])->assertCreated();
    }
}
