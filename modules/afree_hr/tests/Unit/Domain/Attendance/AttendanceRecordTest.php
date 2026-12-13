<?php
declare(strict_types=1);

namespace Afree\Hr\Tests\Unit\Domain\Attendance;

use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Domain\Attendance\AttendanceRecord;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AttendanceRecordTest extends TestCase
{
    public function test_check_in_then_check_out_closes_the_record(): void
    {
        $r = AttendanceRecord::checkIn('emp-1', new DateTimeImmutable('2026-12-14 08:00'), null);
        $r->checkOut(new DateTimeImmutable('2026-12-14 17:00'));
        $this->assertFalse($r->isOpen());
    }

    public function test_second_check_in_is_refused_while_one_is_open(): void
    {
        $open = AttendanceRecord::checkIn('emp-1', new DateTimeImmutable('2026-12-14 08:00'), null);
        $this->expectException(AttendanceException::class);
        AttendanceRecord::checkIn('emp-1', new DateTimeImmutable('2026-12-14 09:00'), $open);
    }

    public function test_check_out_before_check_in_is_refused(): void
    {
        $r = AttendanceRecord::checkIn('emp-1', new DateTimeImmutable('2026-12-14 08:00'), null);
        $this->expectException(AttendanceException::class);
        $r->checkOut(new DateTimeImmutable('2026-12-14 07:00'));
    }

    public function test_check_out_twice_is_refused(): void
    {
        $r = AttendanceRecord::checkIn('emp-1', new DateTimeImmutable('2026-12-14 08:00'), null);
        $r->checkOut(new DateTimeImmutable('2026-12-14 17:00'));
        $this->expectException(AttendanceException::class);
        $r->checkOut(new DateTimeImmutable('2026-12-14 18:00'));
    }
}