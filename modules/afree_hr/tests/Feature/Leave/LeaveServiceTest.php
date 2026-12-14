<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Afree\Hr\Application\Leave\LeaveService;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeaveServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{string, string, string} organization, employee, leave type */
    private function fixture(int $days = 10, int $year = 2026, bool $requiresApproval = true): array
    {
        $organizationId = (string) Str::uuid();
        $employee = Employee::factory()->create(['organization_id' => $organizationId]);
        $typeId = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $typeId,
            'organization_id' => $organizationId,
            'code' => 'ANNUAL',
            'name' => 'Congé annuel',
            'status' => 'active',
            'requires_approval' => $requiresApproval,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'employee_id' => $employee->id,
            'leave_type_id' => $typeId,
            'year' => $year,
            'available_days' => $days,
            'pending_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$organizationId, $employee->id, $typeId];
    }

    public function test_request_reserves_balance_and_approval_debits_it_once(): void
    {
        [$organization, $employee, $type] = $this->fixture(5);
        $service = $this->app->make(LeaveService::class);

        $request = $service->submit($organization, $employee, $type, '2026-12-14', '2026-12-15', null, 10);

        self::assertSame(2, $request->days);
        self::assertSame(2, DB::table('hr_leave_balances')->value('pending_days'));
        $service->decide($organization, $request->id, true, 'Validé', 11);

        self::assertDatabaseHas('hr_leave_requests', ['id' => $request->id, 'status' => 'approved']);
        self::assertDatabaseHas('hr_leave_balances', [
            'employee_id' => $employee,
            'available_days' => 3,
            'pending_days' => 0,
        ]);
        self::assertSame(2, DB::table('hr_leave_request_history')->where('leave_request_id', $request->id)->count());

        try {
            $service->decide($organization, $request->id, true, null, 12);
            self::fail('Une seconde décision doit être refusée.');
        } catch (LeaveException $exception) {
            self::assertSame('hr.leave.invalid_transition', $exception->errorCode);
        }
        self::assertSame(3, DB::table('hr_leave_balances')->value('available_days'));
    }

    public function test_rejection_releases_reserved_days(): void
    {
        [$organization, $employee, $type] = $this->fixture(4);
        $service = $this->app->make(LeaveService::class);
        $request = $service->submit($organization, $employee, $type, '2026-12-14', '2026-12-15', null, 10);

        $service->decide($organization, $request->id, false, 'Période indisponible', 11);

        self::assertDatabaseHas('hr_leave_balances', [
            'employee_id' => $employee,
            'available_days' => 4,
            'pending_days' => 0,
        ]);
        self::assertDatabaseHas('hr_leave_requests', ['id' => $request->id, 'status' => 'rejected']);
    }

    public function test_rejection_requires_a_reason_and_preserves_the_reservation(): void
    {
        [$organization, $employee, $type] = $this->fixture(4);
        $service = $this->app->make(LeaveService::class);
        $request = $service->submit($organization, $employee, $type, '2026-12-14', '2026-12-15', null, 10);

        try {
            $service->decide($organization, $request->id, false, '   ', 11);
            self::fail('Le motif de refus doit être obligatoire.');
        } catch (LeaveException $exception) {
            self::assertSame('hr.leave.decision_note_required', $exception->errorCode);
        }

        self::assertDatabaseHas('hr_leave_requests', ['id' => $request->id, 'status' => 'pending']);
        self::assertSame(2, DB::table('hr_leave_balances')->value('pending_days'));
    }

    public function test_request_across_years_reserves_and_debits_each_annual_balance(): void
    {
        [$organization, $employee, $type] = $this->fixture(1, 2026);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organization,
            'employee_id' => $employee,
            'leave_type_id' => $type,
            'year' => 2027,
            'available_days' => 1,
            'pending_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $service = $this->app->make(LeaveService::class);
        $request = $service->submit($organization, $employee, $type, '2026-12-31', '2027-01-04', null, 10);

        self::assertSame(2, $request->days);
        self::assertSame(2, DB::table('hr_leave_balances')->sum('pending_days'));
        $service->decide($organization, $request->id, true, null, 11);

        self::assertSame(0, DB::table('hr_leave_balances')->sum('available_days'));
        self::assertSame(0, DB::table('hr_leave_balances')->sum('pending_days'));
    }

    public function test_type_without_approval_debits_the_balance_on_submission(): void
    {
        [$organization, $employee, $type] = $this->fixture(3, 2026, false);

        $request = $this->app->make(LeaveService::class)
            ->submit($organization, $employee, $type, '2026-12-14', '2026-12-14', null, 10);

        self::assertSame('approved', $request->status);
        self::assertDatabaseHas('hr_leave_balances', [
            'employee_id' => $employee,
            'available_days' => 2,
            'pending_days' => 0,
        ]);
        self::assertDatabaseHas('hr_leave_request_history', [
            'leave_request_id' => $request->id,
            'change_type' => 'auto_approved',
            'balance_year' => 2026,
        ]);
    }

    public function test_insufficient_balance_rolls_back_request_and_history(): void
    {
        [$organization, $employee, $type] = $this->fixture(1);
        $service = $this->app->make(LeaveService::class);

        try {
            $service->submit($organization, $employee, $type, '2026-12-14', '2026-12-15', null, 10);
            self::fail('Le solde insuffisant doit être refusé.');
        } catch (LeaveException $exception) {
            self::assertSame('hr.leave.insufficient_balance', $exception->errorCode);
        }

        self::assertSame(0, DB::table('hr_leave_requests')->count());
        self::assertSame(0, DB::table('hr_leave_request_history')->count());
        self::assertSame(0, DB::table('hr_leave_balances')->value('pending_days'));
    }

    public function test_overlapping_requests_are_refused_even_for_another_leave_type(): void
    {
        [$organization, $employee, $type] = $this->fixture();
        $anotherType = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $anotherType,
            'organization_id' => $organization,
            'code' => 'SPECIAL',
            'name' => 'Congé spécial',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('hr_leave_balances')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organization,
            'employee_id' => $employee,
            'leave_type_id' => $anotherType,
            'year' => 2026,
            'available_days' => 5,
            'pending_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $service = $this->app->make(LeaveService::class);
        $service->submit($organization, $employee, $type, '2026-12-14', '2026-12-15', null, 10);

        try {
            $service->submit($organization, $employee, $anotherType, '2026-12-15', '2026-12-16', null, 10);
            self::fail('Le chevauchement doit être refusé quel que soit le type.');
        } catch (LeaveException $exception) {
            self::assertSame('hr.leave.overlapping_request', $exception->errorCode);
        }
        self::assertSame(1, DB::table('hr_leave_requests')->count());
    }
}
