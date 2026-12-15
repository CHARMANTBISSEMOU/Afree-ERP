<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeaveCalendarIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_reads_only_approved_overlapping_leaves_in_the_requested_organization_and_team(): void
    {
        $org = (string) Str::uuid();
        $foreignOrg = (string) Str::uuid();
        $team = (string) Str::uuid();
        $otherTeam = (string) Str::uuid();
        $foreignTeam = (string) Str::uuid();
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['organization_id' => $org, 'user_id' => $user->id]);
        $foreignEmployee = Employee::factory()->create(['organization_id' => $foreignOrg, 'user_id' => $user->id]);
        foreach ([[$org, $team], [$org, $otherTeam], [$foreignOrg, $foreignTeam]] as [$organization, $id]) {
            DB::table('hr_teams')->insert(['id' => $id, 'organization_id' => $organization, 'department_id' => (string) Str::uuid(), 'name' => 'Equipe '.$id]);
        }
        DB::table('hr_team_members')->insert([
            ['id' => (string) Str::uuid(), 'organization_id' => $org, 'team_id' => $team, 'user_id' => $user->id],
            ['id' => (string) Str::uuid(), 'organization_id' => $foreignOrg, 'team_id' => $foreignTeam, 'user_id' => $user->id],
        ]);

        $localType = (string) Str::uuid();
        $foreignType = (string) Str::uuid();
        foreach ([[$org, $localType], [$foreignOrg, $foreignType]] as [$organization, $type]) {
            DB::table('hr_leave_types')->insert(['id' => $type, 'organization_id' => $organization, 'code' => 'ANNUAL', 'name' => 'Congé annuel']);
        }
        $passed = (string) Str::uuid();
        foreach ([
            [$passed, $org, $employee->id, $localType, 'approved', '2026-12-10', '2026-12-14'],
            [(string) Str::uuid(), $org, $employee->id, $localType, 'pending', '2026-12-14', '2026-12-15'],
            [(string) Str::uuid(), $org, $employee->id, $localType, 'approved', '2026-12-01', '2026-12-02'],
            [(string) Str::uuid(), $foreignOrg, $foreignEmployee->id, $foreignType, 'approved', '2026-12-13', '2026-12-15'],
        ] as [$id, $organization, $employeeId, $type, $status, $start, $end]) {
            DB::table('hr_leave_requests')->insert([
                'id' => $id, 'organization_id' => $organization, 'employee_id' => $employeeId,
                'leave_type_id' => $type, 'starts_on' => $start, 'ends_on' => $end, 'days' => 2, 'status' => $status,
            ]);
        }
        $query = app(LeaveCalendarQuery::class);
        $entries = $query->approvedBetween($org, '2026-12-14', '2026-12-16', $team);
        self::assertSame([$passed], array_column($entries, 'id'));
        self::assertSame($team, $entries[0]->teamId);
        self::assertSame('ANNUAL', $entries[0]->leaveTypeCode);
        self::assertSame([], $query->approvedBetween($org, '2026-12-14', '2026-12-16', $otherTeam));
        self::assertSame([], $query->approvedBetween($org, '2026-12-14', '2026-12-16', $foreignTeam));
        self::assertSame([$passed], array_column($query->approvedBetween($org, '2026-12-14', '2026-12-16'), 'id'));
    }
}
