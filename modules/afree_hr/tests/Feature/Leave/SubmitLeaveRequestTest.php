<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Application\Leave\LeaveActor;
use Afree\Hr\Application\Leave\SubmitLeaveInput;
use Afree\Hr\Application\Leave\SubmitLeaveRequest;
use Afree\Hr\Domain\Leave\LeaveException;
use DateTimeImmutable as D;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SubmitLeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: string, 1: string, 2: string} organisation, employé, type */
    private function givenBalance(int $available): array
    {
        $org = (string) Str::uuid();
        $employee = (string) Str::uuid();
        $type = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $type, 'organization_id' => $org, 'code' => 'ANNUAL', 'name' => 'Congé annuel',
            'is_paid' => true, 'annual_days' => 25, 'requires_approval' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'employee_id' => $employee,
            'leave_type_id' => $type, 'year' => 2026, 'available_days' => $available, 'pending_days' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$org, $employee, $type];
    }

    public function test_request_is_stored_and_days_are_reserved(): void
    {
        [$org, $employee, $type] = $this->givenBalance(10);

        // lundi 14 au mercredi 16 décembre 2026 : 3 jours ouvrés
        $id = (new SubmitLeaveRequest)->handle(
            new SubmitLeaveInput($employee, $type, new D('2026-12-14'), new D('2026-12-16')),
            new LeaveActor(1, $org),
        );

        $this->assertDatabaseHas('hr_leave_requests', ['id' => $id, 'status' => 'pending', 'days' => 3]);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 10, 'pending_days' => 3]);
    }

    public function test_request_over_the_balance_is_refused_and_nothing_is_saved(): void
    {
        [$org, $employee, $type] = $this->givenBalance(2);

        try {
            (new SubmitLeaveRequest)->handle(
                new SubmitLeaveInput($employee, $type, new D('2026-12-14'), new D('2026-12-16')),
                new LeaveActor(1, $org),
            );
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.insufficient_balance', $e->errorCode);
        }

        $this->assertDatabaseCount('hr_leave_requests', 0);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'pending_days' => 0]);
    }

    public function test_overlapping_request_is_refused(): void
    {
        [$org, $employee, $type] = $this->givenBalance(20);
        $submit = new SubmitLeaveRequest;
        $actor = new LeaveActor(1, $org);
        $submit->handle(new SubmitLeaveInput($employee, $type, new D('2026-12-14'), new D('2026-12-16')), $actor);

        try {
            $submit->handle(new SubmitLeaveInput($employee, $type, new D('2026-12-16'), new D('2026-12-18')), $actor);
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.overlapping_request', $e->errorCode);
        }

        $this->assertDatabaseCount('hr_leave_requests', 1);
    }

    public function test_employee_without_balance_cannot_request(): void
    {
        [$org, , $type] = $this->givenBalance(10);

        $this->expectException(LeaveException::class);
        (new SubmitLeaveRequest)->handle(
            new SubmitLeaveInput((string) Str::uuid(), $type, new D('2026-12-14'), new D('2026-12-16')),
            new LeaveActor(1, $org),
        );
    }
}