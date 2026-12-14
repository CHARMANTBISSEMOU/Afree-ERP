<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeaveRoutesIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);
        DB::table('base_module_installations')->upsert(
            [[
                'organization_id' => $id,
                'module_id' => 'afree_hr',
                'state' => 'active',
                'manifest' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at'],
        );

        return $id;
    }

    /** @param list<string> $permissions */
    private function member(string $organizationId, array $permissions): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $organizationId,
        ]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'hr-leave-'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        $permissions[] = ModuleLifecycle::permission('afree_hr');
        foreach (array_unique($permissions) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId]);
        }

        return $user;
    }

    private function leaveTypeAndBalance(string $organizationId, string $employeeId): string
    {
        $typeId = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $typeId,
            'organization_id' => $organizationId,
            'code' => 'ANNUAL',
            'name' => 'Congé annuel',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'employee_id' => $employeeId,
            'leave_type_id' => $typeId,
            'year' => 2026,
            'available_days' => 5,
            'pending_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $typeId;
    }


    public function test_web_submission_and_actual_team_approval_are_audited_once(): void
    {
        $this->withoutVite();
        $organization = $this->organization();
        $employeeUser = $this->member($organization, ['hr.leave.request', 'hr.leave.read', 'hr.leave.history']);
        $employee = Employee::factory()->create(['organization_id' => $organization, 'user_id' => $employeeUser->id]);
        $type = $this->leaveTypeAndBalance($organization, $employee->id);
        $manager = $this->member($organization, ['hr.leave.approve', 'hr.leave.read', 'hr.leave.history']);
        $outside = $this->member($organization, ['hr.leave.approve', 'hr.leave.read', 'hr.leave.history']);
        $outsideUser = $this->member($organization, ['hr.leave.request']);
        Employee::factory()->create(['organization_id' => $organization, 'user_id' => $outsideUser->id]);
        $department = (string) Str::uuid();
        DB::table('hr_departments')->insert(['id' => $department, 'organization_id' => $organization, 'name' => 'Commerce']);
        foreach ([[$manager, $employeeUser], [$outside, $outsideUser]] as [$lead, $member]) {
            $team = (string) Str::uuid();
            DB::table('hr_teams')->insert(['id' => $team, 'organization_id' => $organization, 'department_id' => $department,
                'lead_user_id' => $lead->id, 'name' => 'Equipe '.$lead->id]);
            DB::table('hr_team_members')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organization,
                'team_id' => $team, 'user_id' => $member->id]);
        }

        $this->actingAs($employeeUser)->withSession(['organization_id' => $organization]);
        $this->get('/espace/afree_hr/leaves')->assertOk()->assertSee('Congés');
        $this->post('/espace/afree_hr/leaves', [
            'leave_type_id' => $type, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14',
            'reason' => 'Rendez-vous fictif',
        ])->assertRedirect('/espace/afree_hr/leaves');
        $id = DB::table('hr_leave_requests')->where('employee_id', $employee->id)->value('id');
        self::assertNotNull($id);

        $this->actingAs($outside)->withSession(['organization_id' => $organization]);
        $this->get('/espace/afree_hr/leaves')->assertOk()->assertDontSee('Rendez-vous fictif');
        $this->postJson("/api/v1/hr/leaves/{$id}/approve")->assertForbidden();
        $this->getJson("/api/v1/hr/leaves/{$id}/history")->assertForbidden();
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee->id, 'available_days' => 5, 'pending_days' => 1]);
        $this->get("/espace/afree_hr/leaves/{$id}/history")->assertForbidden();
        $this->assertDatabaseCount('hr_leave_request_history', 1);

        $this->actingAs($manager)->withSession(['organization_id' => $organization]);
        $this->get('/espace/afree_hr/leaves')->assertOk()->assertSee('Rendez-vous fictif');
        $this->postJson("/api/v1/hr/leaves/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/hr/leaves/{$id}/approve")->assertUnprocessable();
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee->id, 'available_days' => 4, 'pending_days' => 0]);
        $this->getJson("/api/v1/hr/leaves/{$id}/history")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.change_type', 'requested')->assertJsonPath('data.1.change_type', 'approved')
            ->assertJsonPath('data.1.actor_user_id', $manager->id);
        $this->actingAs($employeeUser)->withSession(['organization_id' => $organization]);
        $this->get("/espace/afree_hr/leaves/{$id}/history")->assertOk()->assertSee('Rendez-vous fictif');
    }
}
