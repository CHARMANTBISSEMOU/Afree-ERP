<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Application\Leave\DecideLeaveRequest;
use Afree\Hr\Application\Leave\EmployeeScope;
use Afree\Hr\Application\Leave\LeaveActor;
use Afree\Hr\Application\Leave\LeaveApplicationException;
use Afree\Hr\Application\Leave\SubmitLeaveInput;
use Afree\Hr\Application\Leave\SubmitLeaveRequest;
use Afree\Hr\Domain\Leave\LeaveException;
use DateTimeImmutable as D;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DecideLeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: string, 1: string, 2: string, 3: string} organisation, employé, type, demande */
    private function pendingRequest(): array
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
            'leave_type_id' => $type, 'year' => 2026, 'available_days' => 10, 'pending_days' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = (new SubmitLeaveRequest)->handle(
            new SubmitLeaveInput($employee, $type, new D('2026-12-14'), new D('2026-12-16')),
            new LeaveActor(1, $org),
        );

        return [$org, $employee, $type, $request];
    }

    private function scope(bool $manages): EmployeeScope
    {
        return new class($manages) implements EmployeeScope
        {
            public function __construct(private readonly bool $manages) {}

            public function manages(int $userId, string $organizationId, string $employeeId): bool
            {
                return $this->manages;
            }
        };
    }

    public function test_approval_debits_the_balance(): void
    {
        [$org, $employee, , $request] = $this->pendingRequest();

        (new DecideLeaveRequest($this->scope(true)))->approve($request, new LeaveActor(2, $org), 'Bon repos');

        $this->assertDatabaseHas('hr_leave_requests', ['id' => $request, 'status' => 'approved', 'decided_by_user_id' => 2]);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 7, 'pending_days' => 0]);
    }

    public function test_rejection_releases_the_reserved_days(): void
    {
        [$org, $employee, , $request] = $this->pendingRequest();

        (new DecideLeaveRequest($this->scope(true)))->reject($request, new LeaveActor(2, $org));

        $this->assertDatabaseHas('hr_leave_requests', ['id' => $request, 'status' => 'rejected']);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 10, 'pending_days' => 0]);
    }

    public function test_manager_of_another_team_is_refused_and_nothing_changes(): void
    {
        [$org, $employee, , $request] = $this->pendingRequest();

        try {
            (new DecideLeaveRequest($this->scope(false)))->approve($request, new LeaveActor(3, $org));
            $this->fail('Une exception était attendue.');
        } catch (LeaveApplicationException $e) {
            $this->assertSame('hr.leave.forbidden_scope', $e->errorCode);
        }

        $this->assertDatabaseHas('hr_leave_requests', ['id' => $request, 'status' => 'pending']);
        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 10, 'pending_days' => 3]);
    }

    public function test_second_decision_is_refused_and_balance_is_unchanged(): void
    {
        [$org, $employee, , $request] = $this->pendingRequest();
        $decide = new DecideLeaveRequest($this->scope(true));
        $decide->approve($request, new LeaveActor(2, $org));

        try {
            $decide->approve($request, new LeaveActor(2, $org));
            $this->fail('Une exception était attendue.');
        } catch (LeaveException $e) {
            $this->assertSame('hr.leave.invalid_transition', $e->errorCode);
        }

        $this->assertDatabaseHas('hr_leave_balances', ['employee_id' => $employee, 'available_days' => 7, 'pending_days' => 0]);
    }

    public function test_request_of_another_organization_is_not_found(): void
    {
        [, , , $request] = $this->pendingRequest();

        $this->expectException(LeaveApplicationException::class);
        (new DecideLeaveRequest($this->scope(true)))->approve($request, new LeaveActor(2, (string) Str::uuid()));
    }
}