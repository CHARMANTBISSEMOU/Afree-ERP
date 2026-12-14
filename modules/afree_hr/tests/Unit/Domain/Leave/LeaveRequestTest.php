<?php
declare(strict_types=1);

namespace Afree\Hr\Tests\Unit\Domain\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest;
use Afree\Hr\Domain\Leave\WorkingDays;
use DateTimeImmutable as D;
use Tests\TestCase;

final class LeaveRequestTest extends TestCase
{
    public function test_working_days_exclude_weekends(): void
    {
        // lundi 14 au dimanche 20 décembre 2026 = 5 jours ouvrés
        $this->assertSame(5, WorkingDays::between(new D('2026-12-14'), new D('2026-12-20')));
    }

    public function test_request_reserves_days_then_approval_debits(): void
    {
        $balance = new LeaveBalance('emp-1', 10);
        $r = LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-16'), $balance, []);
        $this->assertSame(7, $balance->remaining());
        $r->approve($balance);
        $this->assertSame(7, $balance->remaining());
        $this->assertSame('approved', $r->status());
    }

    public function test_rejection_releases_the_days(): void
    {
        $balance = new LeaveBalance('emp-1', 10);
        $r = LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-16'), $balance, []);
        $r->reject($balance);
        $this->assertSame(10, $balance->remaining());
    }

    public function test_request_over_the_balance_is_refused_and_balance_unchanged(): void
    {
        $balance = new LeaveBalance('emp-1', 1);
        try {
            LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-15'), $balance, []);
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.insufficient_balance', $e->errorCode);
        }
        $this->assertSame(1, $balance->remaining());
    }

    public function test_overlapping_request_is_refused(): void
    {
        $balance = new LeaveBalance('emp-1', 20);
        $first = LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-16'), $balance, []);
        $this->expectException(LeaveException::class);
        LeaveRequest::submit('emp-1', new D('2026-12-16'), new D('2026-12-18'), $balance, [$first]);
    }

    public function test_period_with_only_a_weekend_is_refused(): void
    {
        $this->expectException(LeaveException::class);
        LeaveRequest::submit('emp-1', new D('2026-12-19'), new D('2026-12-20'), new LeaveBalance('emp-1', 5), []);
    }

    public function test_second_decision_on_same_request_is_refused(): void
    {
        $balance = new LeaveBalance('emp-1', 10);
        $r = LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-14'), $balance, []);
        $r->approve($balance);
        $this->expectException(LeaveException::class);
        $r->approve($balance);
    }
}