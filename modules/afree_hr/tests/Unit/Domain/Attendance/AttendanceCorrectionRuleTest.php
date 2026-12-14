<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit\Domain\Attendance;

use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Domain\Attendance\AttendanceRecord;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

final class AttendanceCorrectionRuleTest extends TestCase
{
    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-14 '.$time, new DateTimeZone('UTC'));
    }

    private function open(): AttendanceRecord
    {
        return AttendanceRecord::restore('emp-1', $this->at('08:00:00'), null);
    }

    private function closed(): AttendanceRecord
    {
        return AttendanceRecord::restore('emp-1', $this->at('08:00:00'), $this->at('17:00:00'));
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

    public function test_a_missing_check_out_can_be_added_to_an_open_record(): void
    {
        $corrected = $this->open()->corrected(null, $this->at('17:00:00'), 'Oubli de pointer le départ', $this->at('18:00:00'));

        $this->assertFalse($corrected->isOpen());
        $this->assertEquals($this->at('17:00:00'), $corrected->checkOutAt());
    }

    public function test_the_check_in_of_a_closed_record_can_be_moved(): void
    {
        $corrected = $this->closed()->corrected($this->at('07:30:00'), null, 'Arrivée mal enregistrée', $this->at('18:00:00'));

        $this->assertEquals($this->at('07:30:00'), $corrected->checkInAt);
        $this->assertEquals($this->at('17:00:00'), $corrected->checkOutAt());
    }

    public function test_a_reason_is_required(): void
    {
        $code = $this->errorCode(fn () => $this->open()->corrected(null, $this->at('17:00:00'), '   ', $this->at('18:00:00')));

        $this->assertSame('hr.attendance.reason_required', $code);
    }

    public function test_a_correction_that_changes_nothing_is_refused(): void
    {
        $code = $this->errorCode(fn () => $this->closed()->corrected($this->at('08:00:00'), $this->at('17:00:00'), 'Rien', $this->at('18:00:00')));

        $this->assertSame('hr.attendance.no_change', $code);
    }

    public function test_a_correction_in_the_future_is_refused(): void
    {
        $code = $this->errorCode(fn () => $this->open()->corrected(null, $this->at('19:00:00'), 'Trop tard', $this->at('18:00:00')));

        $this->assertSame('hr.attendance.in_future', $code);
    }

    public function test_a_check_out_before_the_check_in_is_refused(): void
    {
        $code = $this->errorCode(fn () => $this->open()->corrected(null, $this->at('07:00:00'), 'Incohérent', $this->at('18:00:00')));

        $this->assertSame('hr.attendance.invalid_order', $code);
    }
}
