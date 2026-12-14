<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Application\Leave\DecideLeaveRequest;
use Afree\Hr\Application\Leave\EmployeeScope;
use Afree\Hr\Application\Leave\LeaveActor;
use Afree\Hr\Application\Leave\LeaveApplicationException;
use Afree\Hr\Infrastructure\TeamEmployeeScope;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TeamEmployeeScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_scope_is_bound_and_refuses_an_unknown_employee(): void
    {
        $org = $this->organization();
        $lead = $this->member($org);
        $scope = $this->app->make(EmployeeScope::class);

        self::assertInstanceOf(TeamEmployeeScope::class, $scope);
        self::assertFalse($scope->manages($lead, $org, (string) Str::uuid()));
    }

    public function test_only_an_active_lead_of_the_employees_team_can_decide(): void
    {
        $this->createTeamFixtureTables();
        $org = $this->organization();
        $other = $this->organization();
        $lead = $this->member($org);
        $colleague = $this->member($org);
        $ownerElsewhere = $this->member($other);
        $inactiveLead = $this->member($org, active: false);
        $employeeUser = $this->member($org);
        $employee = (string) Str::uuid();
        DB::table('hr_employees')->insert([
            'id' => $employee, 'organization_id' => $org, 'employee_number' => 'RH-001',
            'first_name' => 'Camille', 'last_name' => 'Recette',
            'hire_date' => '2026-01-01', 'user_id' => $employeeUser,
        ]);
        $team = $this->team($org, $lead);
        $this->attachMember($team, $org, $employeeUser);
        $this->attachMember($this->team($org, $colleague), $other, $employeeUser);
        $this->attachMember($this->team($org, $inactiveLead), $org, $employeeUser);

        $scope = $this->app->make(EmployeeScope::class);
        self::assertTrue($scope->manages($lead, $org, $employee));
        self::assertFalse($scope->manages($colleague, $org, $employee));
        self::assertFalse($scope->manages($ownerElsewhere, $other, $employee));
        self::assertFalse($scope->manages($inactiveLead, $org, $employee));

        $type = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $type, 'organization_id' => $org, 'code' => 'ANNUAL', 'name' => 'Congé annuel',
        ]);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'employee_id' => $employee,
            'leave_type_id' => $type, 'year' => 2026, 'available_days' => 8, 'pending_days' => 2,
        ]);
        $request = (string) Str::uuid();
        DB::table('hr_leave_requests')->insert([
            'id' => $request, 'organization_id' => $org, 'employee_id' => $employee,
            'leave_type_id' => $type, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15',
            'days' => 2, 'status' => 'pending',
        ]);
        $decision = $this->app->make(DecideLeaveRequest::class);
        try {
            $decision->reject($request, new LeaveActor($colleague, $org));
            self::fail('Un responsable hors périmètre ne peut pas refuser la demande.');
        } catch (LeaveApplicationException $exception) {
            self::assertSame('hr.leave.forbidden_scope', $exception->errorCode);
        }
        $this->assertDatabaseHas('hr_leave_requests', ['id' => $request, 'status' => 'pending']);
        $decision->approve($request, new LeaveActor($lead, $org));
        $this->assertDatabaseHas('hr_leave_requests', ['id' => $request, 'status' => 'approved']);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 6, 'pending_days' => 0]);

        DB::table('hr_employees')->where('id', $employee)->update(['user_id' => null]);
        self::assertFalse($scope->manages($lead, $org, $employee));
    }

    private function organization(): string
    {
        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => $org]);

        return $org;
    }

    private function member(string $org, bool $active = true): int
    {
        $user = User::factory()->create();
        DB::table('base_memberships')->insert(['organization_id' => $org, 'user_id' => $user->id, 'active' => $active]);

        return (int) $user->id;
    }

    private function team(string $org, int $lead): string
    {
        $team = (string) Str::uuid();
        DB::table('hr_teams')->insert([
            'id' => $team, 'organization_id' => $org, 'lead_user_id' => $lead,
            'department_id' => (string) Str::uuid(), 'name' => 'Équipe '.$lead,
        ]);

        return $team;
    }

    private function attachMember(string $team, string $organization, int $userId): void
    {
        DB::table('hr_team_members')->insert([
            'id' => (string) Str::uuid(), 'team_id' => $team,
            'organization_id' => $organization, 'user_id' => $userId,
        ]);
    }

    // Schéma minimal de test calqué sur le lot Équipes non encore intégré.
    private function createTeamFixtureTables(): void
    {
        if (Schema::hasTable('hr_teams') && Schema::hasTable('hr_team_members')) {
            return;
        }
        Schema::create('hr_teams', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->unsignedBigInteger('lead_user_id');
            $table->uuid('department_id');
            $table->string('name');
        });
        Schema::create('hr_team_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('organization_id');
            $table->unsignedBigInteger('user_id');
        });
    }
}
