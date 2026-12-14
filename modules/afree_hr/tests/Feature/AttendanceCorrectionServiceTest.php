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

final class AttendanceCorrectionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $time, string $date = '2026-12-14'): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' '.$time, new DateTimeZone('UTC'));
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

    public function test_adding_a_missing_check_out_closes_the_record_and_writes_the_trace(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $record = $this->service()->checkIn($org, $emp, $this->at('08:00:00'));

        $updated = $this->service()->correct($org, $record->id, null, $this->at('17:00:00'), 'Oubli de pointer le départ', $this->at('18:00:00'), 7);

        $this->assertSame('corrected', $updated->status);
        $this->assertNotNull($updated->check_out_at);

        $log = DB::table('hr_attendance_corrections')->first();
        $this->assertSame($record->id, $log->attendance_record_id);
        $this->assertSame($emp, $log->employee_id);
        $this->assertSame('open', $log->old_status);
        $this->assertNull($log->old_check_out_at);
        $this->assertSame('corrected', $log->new_status);
        $this->assertNotNull($log->new_check_out_at);
        $this->assertSame(7, (int) $log->corrected_by);
        $this->assertSame('Oubli de pointer le départ', $log->reason);
        $this->assertNotNull($log->created_at);
    }

    public function test_moving_the_check_in_keeps_an_open_record_open_and_follows_the_local_day(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $record = $this->service()->checkIn($org, $emp, $this->at('08:00:00'));

        // 22h30 UTC la veille = 23h30 à Douala le 13.
        $updated = $this->service()->correct($org, $record->id, $this->at('22:30:00', '2026-12-13'), null, 'Arrivée la veille au soir', $this->at('18:00:00'), 7);

        $this->assertSame('open', $updated->status);
        $this->assertNull($updated->check_out_at);
        $this->assertSame('2026-12-13', $updated->work_on->format('Y-m-d'));
    }

    public function test_an_unknown_record_is_refused_without_a_trace(): void
    {
        $code = $this->errorCode(fn () => $this->service()->correct((string) Str::uuid(), (string) Str::uuid(), null, $this->at('17:00:00'), 'Motif', $this->at('18:00:00'), 7));

        $this->assertSame('hr.attendance.not_found', $code);
        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
    }

    public function test_a_record_of_another_organization_cannot_be_corrected(): void
    {
        $record = $this->service()->checkIn((string) Str::uuid(), (string) Str::uuid(), $this->at('08:00:00'));

        $code = $this->errorCode(fn () => $this->service()->correct((string) Str::uuid(), $record->id, null, $this->at('17:00:00'), 'Motif', $this->at('18:00:00'), 7));

        $this->assertSame('hr.attendance.not_found', $code);
        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
    }

    public function test_a_refused_correction_leaves_the_record_untouched_and_without_trace(): void
    {
        $org = (string) Str::uuid();
        $record = $this->service()->checkIn($org, (string) Str::uuid(), $this->at('08:00:00'));

        $code = $this->errorCode(fn () => $this->service()->correct($org, $record->id, null, $this->at('07:00:00'), 'Incohérent', $this->at('18:00:00'), 7));

        $this->assertSame('hr.attendance.invalid_order', $code);
        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
        $this->assertSame('open', DB::table('hr_attendance_records')->where('id', $record->id)->value('status'));
    }

    public function test_every_correction_adds_a_trace_line(): void
    {
        $org = (string) Str::uuid();
        $record = $this->service()->checkIn($org, (string) Str::uuid(), $this->at('08:00:00'));

        $this->service()->correct($org, $record->id, null, $this->at('17:00:00'), 'Départ oublié', $this->at('18:00:00'), 7);
        $this->service()->correct($org, $record->id, null, $this->at('16:30:00'), 'Départ réel à 16h30', $this->at('18:00:00'), 8);

        $this->assertSame(2, DB::table('hr_attendance_corrections')->count());
        $this->assertSame([7, 8], DB::table('hr_attendance_corrections')->orderBy('created_at')->orderBy('corrected_by')->pluck('corrected_by')->map(fn ($id) => (int) $id)->all());
    }
}
