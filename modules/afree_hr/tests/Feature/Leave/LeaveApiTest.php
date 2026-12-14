<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeaveApiTest extends TestCase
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

    private function createTeamTables(): void
    {
        if (! Schema::hasTable('hr_teams')) {
            Schema::create('hr_teams', function ($table): void {
                $table->uuid('id')->primary();
                $table->uuid('organization_id');
                $table->unsignedBigInteger('lead_user_id')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('hr_team_members')) {
            Schema::create('hr_team_members', function ($table): void {
                $table->uuid('id')->primary();
                $table->uuid('organization_id');
                $table->uuid('team_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamps();
            });
        }
    }

    public function test_employee_can_submit_own_request_but_not_for_another_employee(): void
    {
        $organization = $this->organization();
        $user = $this->member($organization, ['hr.leave.request', 'hr.leave.read']);
        $employee = Employee::factory()->create(['organization_id' => $organization, 'user_id' => $user->id]);
        $other = Employee::factory()->create(['organization_id' => $organization]);
        $type = $this->leaveTypeAndBalance($organization, $employee->id);
        $this->actingAs($user)->withSession(['organization_id' => $organization]);

        $this->postJson('/api/v1/hr/leaves', [
            'leave_type_id' => $type,
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-14',
        ])->assertCreated()->assertJsonPath('data.employee_id', $employee->id);
        $this->postJson('/api/v1/hr/leaves', [
            'employee_id' => $other->id,
            'leave_type_id' => $type,
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-16',
        ])->assertForbidden();

        self::assertSame(1, DB::table('hr_leave_requests')->count());
        self::assertSame(1, DB::table('hr_leave_balances')->value('pending_days'));
    }

    public function test_approval_permission_alone_does_not_bypass_team_scope(): void
    {
        $organization = $this->organization();
        $employeeUser = $this->member($organization, ['hr.leave.request']);
        $employee = Employee::factory()->create(['organization_id' => $organization, 'user_id' => $employeeUser->id]);
        $type = $this->leaveTypeAndBalance($organization, $employee->id);
        $manager = $this->member($organization, ['hr.leave.approve']);
        $this->actingAs($employeeUser)->withSession(['organization_id' => $organization]);
        $response = $this->postJson('/api/v1/hr/leaves', [
            'leave_type_id' => $type,
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-14',
        ])->assertCreated();
        $requestId = $response->json('data.id');

        $this->actingAs($manager)->withSession(['organization_id' => $organization])
            ->postJson('/api/v1/hr/leaves/'.$requestId.'/approve')
            ->assertForbidden();

        self::assertDatabaseHas('hr_leave_requests', ['id' => $requestId, 'status' => 'pending']);
        self::assertSame(1, DB::table('hr_leave_balances')->value('pending_days'));
    }

    public function test_manager_in_scope_can_approve_and_debit_the_balance(): void
    {
        $this->createTeamTables();
        $organization = $this->organization();
        $employeeUser = $this->member($organization, ['hr.leave.request']);
        $employee = Employee::factory()->create(['organization_id' => $organization, 'user_id' => $employeeUser->id]);
        $outsideEmployee = Employee::factory()->create(['organization_id' => $organization]);
        $type = $this->leaveTypeAndBalance($organization, $employee->id);
        $manager = $this->member($organization, ['hr.leave.approve', 'hr.leave.read']);
        $this->actingAs($employeeUser)->withSession(['organization_id' => $organization]);
        $response = $this->postJson('/api/v1/hr/leaves', [
            'leave_type_id' => $type,
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-14',
        ])->assertCreated();
        $requestId = $response->json('data.id');
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organization,
            'employee_id' => $outsideEmployee->id,
            'leave_type_id' => $type,
            'year' => 2026,
            'available_days' => 5,
            'pending_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $outsideRequest = $this->app->make(\Afree\Hr\Application\Leave\LeaveService::class)
            ->submit($organization, $outsideEmployee->id, $type, '2026-12-16', '2026-12-16', null, 12);
        $teamId = (string) Str::uuid();
        DB::table('hr_teams')->insert([
            'id' => $teamId,
            'organization_id' => $organization,
            'lead_user_id' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('hr_team_members')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organization,
            'team_id' => $teamId,
            'user_id' => $employeeUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)->withSession(['organization_id' => $organization])
            ->getJson('/api/v1/hr/leaves')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
        $this->actingAs($manager)->withSession(['organization_id' => $organization])
            ->postJson('/api/v1/hr/leaves/'.$requestId.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->postJson('/api/v1/hr/leaves/'.$outsideRequest->id.'/approve')->assertForbidden();

        self::assertDatabaseHas('hr_leave_balances', [
            'employee_id' => $employee->id,
            'available_days' => 4,
            'pending_days' => 0,
        ]);
        self::assertDatabaseHas('hr_leave_requests', ['id' => $outsideRequest->id, 'status' => 'pending']);
    }
}
