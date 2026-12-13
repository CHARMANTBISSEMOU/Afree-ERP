<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Application\Attendance\AttendanceService;
use Afree\Hr\Domain\Attendance\AttendanceException;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-14 '.$time, new DateTimeZone('UTC'));
    }

    private function service(): AttendanceService
    {
        return $this->app->make(AttendanceService::class);
    }

    private function errorCode(callable $action): string
    {
        try {
            $action();
        } catch (AttendanceException $e) {
            return $e->errorCode;
        }
        $this->fail('Une AttendanceException était attendue.');
    }

    public function test_check_in_creates_an_open_record(): void
    {
        $record = $this->service()->checkIn((string) Str::uuid(), (string) Str::uuid(), $this->at('08:00:00'));

        $this->assertSame('open', $record->status);
        $this->assertNull($record->check_out_at);
    }

    public function test_second_check_in_is_refused_and_leaves_one_record(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $this->service()->checkIn($org, $emp, $this->at('08:00:00'));

        $code = $this->errorCode(fn () => $this->service()->checkIn($org, $emp, $this->at('09:00:00')));

        $this->assertSame('hr.attendance.already_checked_in', $code);
        $this->assertSame(1, DB::table('hr_attendance_records')->count());
    }

    public function test_check_out_closes_the_open_record(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $this->service()->checkIn($org, $emp, $this->at('08:00:00'));

        $record = $this->service()->checkOut($org, $emp, $this->at('17:00:00'));

        $this->assertSame('closed', $record->status);
        $this->assertNotNull($record->check_out_at);
    }

    public function test_check_out_without_check_in_is_refused(): void
    {
        $code = $this->errorCode(fn () => $this->service()->checkOut((string) Str::uuid(), (string) Str::uuid(), $this->at('17:00:00')));

        $this->assertSame('hr.attendance.not_checked_in', $code);
    }

    public function test_check_out_before_check_in_is_refused_and_record_stays_open(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $this->service()->checkIn($org, $emp, $this->at('08:00:00'));

        $code = $this->errorCode(fn () => $this->service()->checkOut($org, $emp, $this->at('07:00:00')));

        $this->assertSame('hr.attendance.invalid_order', $code);
        $this->assertSame(1, DB::table('hr_attendance_records')->whereNull('check_out_at')->count());
    }

    public function test_a_new_check_in_is_allowed_after_check_out(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $this->service()->checkIn($org, $emp, $this->at('08:00:00'));
        $this->service()->checkOut($org, $emp, $this->at('12:00:00'));
        $this->service()->checkIn($org, $emp, $this->at('13:00:00'));

        $this->assertSame(2, DB::table('hr_attendance_records')->count());
    }
}
