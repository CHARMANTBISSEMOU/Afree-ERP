<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function record(string $org, string $employee, ?string $checkOut = null): void
    {
        DB::table('hr_attendance_records')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'employee_id' => $employee,
            'work_on' => '2026-12-14',
            'check_in_at' => '2026-12-14 08:00:00',
            'check_out_at' => $checkOut,
            'status' => $checkOut === null ? 'open' : 'closed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_two_open_records_for_the_same_employee_are_refused_by_the_database(): void
    {
        $org = (string) Str::uuid();
        $employee = (string) Str::uuid();
        $this->record($org, $employee);

        $this->expectException(QueryException::class);
        $this->record($org, $employee);
    }

    public function test_a_new_record_is_allowed_once_the_previous_one_is_closed(): void
    {
        $org = (string) Str::uuid();
        $employee = (string) Str::uuid();
        $this->record($org, $employee, '2026-12-14 17:00:00');
        $this->record($org, $employee);

        $this->assertSame(2, DB::table('hr_attendance_records')->count());
    }

    public function test_two_employees_can_each_have_an_open_record(): void
    {
        $org = (string) Str::uuid();
        $this->record($org, (string) Str::uuid());
        $this->record($org, (string) Str::uuid());

        $this->assertSame(2, DB::table('hr_attendance_records')->count());
    }

    public function test_the_same_employee_id_in_another_organization_is_independent(): void
    {
        $employee = (string) Str::uuid();
        $this->record((string) Str::uuid(), $employee);
        $this->record((string) Str::uuid(), $employee);

        $this->assertSame(2, DB::table('hr_attendance_records')->count());
    }
}
