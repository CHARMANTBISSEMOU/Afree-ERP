<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les contraintes CHECK ne sont créées que sur PostgreSQL.');
        }
    }

    /** @param array<string, mixed> $overrides */
    private function insert(array $overrides = []): void
    {
        DB::table('hr_attendance_records')->insert(array_merge([
            'id' => (string) Str::uuid(),
            'organization_id' => (string) Str::uuid(),
            'employee_id' => (string) Str::uuid(),
            'work_on' => '2026-12-14',
            'check_in_at' => '2026-12-14 08:00:00',
            'check_out_at' => '2026-12-14 17:00:00',
            'status' => 'closed',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_a_valid_closed_record_is_accepted(): void
    {
        $this->insert();

        $this->assertSame(1, DB::table('hr_attendance_records')->count());
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('hr_attendance_status_check');

        $this->insert(['status' => 'bogus']);
    }

    public function test_a_check_out_before_the_check_in_is_refused(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('hr_attendance_order_check');

        $this->insert(['check_out_at' => '2026-12-14 07:00:00']);
    }

    public function test_an_open_record_cannot_have_a_check_out(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('hr_attendance_open_check');

        $this->insert(['status' => 'open']);
    }

    public function test_a_closed_record_must_have_a_check_out(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('hr_attendance_open_check');

        $this->insert(['status' => 'closed', 'check_out_at' => null]);
    }
}
