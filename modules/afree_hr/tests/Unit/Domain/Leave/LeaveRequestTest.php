<?php
declare(strict_types=1);

namespace Afree\Hr\Tests\Unit\Domain\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest;
use Afree\Hr\Domain\Leave\WorkingDays;
use DateTimeImmutable as D;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_another_employee_can_request_the_same_dates(): void
    {
        $from = new D('2026-12-14');
        $to = new D('2026-12-16');
        $firstBalance = new LeaveBalance('emp-1', 10);
        $secondBalance = new LeaveBalance('emp-2', 8);
        $first = LeaveRequest::submit('emp-1', $from, $to, $firstBalance, []);

        $second = LeaveRequest::submit('emp-2', $from, $to, $secondBalance, [$first]);

        $this->assertSame('emp-2', $second->employeeId);
        $this->assertSame(7, $firstBalance->remaining());
        $this->assertSame(5, $secondBalance->remaining());
    }

    public function test_submission_with_another_employees_balance_changes_neither_balance(): void
    {
        $ownBalance = new LeaveBalance('emp-1', 10);
        $otherBalance = new LeaveBalance('emp-2', 8);

        try {
            LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-16'), $otherBalance, []);
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.wrong_employee_balance', $e->errorCode);
        }

        $this->assertSame(10, $ownBalance->remaining());
        $this->assertSame(8, $otherBalance->remaining());
    }

    public static function leaveDecisions(): array
    {
        return [
            'approbation' => ['approve', 'approved', 7],
            'refus' => ['reject', 'rejected', 10],
        ];
    }

    #[DataProvider('leaveDecisions')]
    public function test_decision_with_another_employees_balance_changes_neither_balance(
        string $decision,
        string $status,
        int $remaining,
    ): void {
        $ownBalance = new LeaveBalance('emp-1', 10);
        $otherBalance = new LeaveBalance('emp-2', 8);
        $from = new D('2026-12-14');
        $to = new D('2026-12-16');
        $request = LeaveRequest::submit('emp-1', $from, $to, $ownBalance, []);
        $otherRequest = LeaveRequest::submit('emp-2', $from, $to, $otherBalance, []);

        try {
            $request->$decision($otherBalance);
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.wrong_employee_balance', $e->errorCode);
        }

        $this->assertSame('pending', $request->status());
        $this->assertSame(7, $ownBalance->remaining());
        $this->assertSame(5, $otherBalance->remaining());
        $otherRequest->reject($otherBalance);
        $this->assertSame(8, $otherBalance->remaining());

        $request->$decision($ownBalance);
        $this->assertSame($status, $request->status());
        $this->assertSame($remaining, $ownBalance->remaining());
    }

    public function test_second_decision_on_same_request_is_refused(): void
    {
        $balance = new LeaveBalance('emp-1', 10);
        $r = LeaveRequest::submit('emp-1', new D('2026-12-14'), new D('2026-12-14'), $balance, []);
        $r->approve($balance);
        $this->expectException(LeaveException::class);
        $r->approve($balance);
    }

    public function test_balance_cannot_be_debited_or_released_without_reservation(): void
    {
        $balance = new LeaveBalance('emp-1', 5);

        try {
            $balance->commit(1);
            $this->fail('Un débit sans réservation doit être refusé.');
        } catch (LeaveException $exception) {
            $this->assertSame('hr.leave.invalid_transition', $exception->errorCode);
        }

        try {
            $balance->release(1);
            $this->fail('Une libération sans réservation doit être refusée.');
        } catch (LeaveException $exception) {
            $this->assertSame('hr.leave.invalid_transition', $exception->errorCode);
        }
        $this->assertSame(5, $balance->remaining());
    }
}
