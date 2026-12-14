<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

final class LeaveCalendarQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_returns_only_approved_requests_in_the_requested_organization(): void
    {
        $organization = (string) Str::uuid();
        $otherOrganization = (string) Str::uuid();
        $type = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $type,
            'organization_id' => $organization,
            'code' => 'ANNUAL',
            'name' => 'Congé annuel',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('hr_leave_types')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $otherOrganization,
            'code' => 'ANNUAL',
            'name' => 'Annual leave',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $employee = (string) Str::uuid();
        foreach ([
            [$organization, $employee, 'approved'],
            [$organization, (string) Str::uuid(), 'pending'],
            [$otherOrganization, $employee, 'approved'],
        ] as [$org, $employeeId, $status]) {
            DB::table('hr_leave_requests')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $org,
                'employee_id' => $employeeId,
                'leave_type_id' => DB::table('hr_leave_types')->where('organization_id', $org)->value('id'),
                'starts_on' => '2026-12-14',
                'ends_on' => '2026-12-15',
                'days' => 2,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $entries = $this->app->make(LeaveCalendarQuery::class)
            ->forEmployees($organization, [$employee], '2026-12-01', '2026-12-31');

        self::assertCount(1, $entries);
        self::assertSame($employee, $entries[0]->employeeId);
        self::assertSame('2026-12-14', $entries[0]->startsOn);
        self::assertSame('2026-12-15', $entries[0]->endsOn);
    }

    public function test_calendar_rejects_an_invalid_or_reversed_period(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->app->make(LeaveCalendarQuery::class)
            ->forEmployees((string) Str::uuid(), [], '2026-02-30', '2026-01-01');
    }
}
