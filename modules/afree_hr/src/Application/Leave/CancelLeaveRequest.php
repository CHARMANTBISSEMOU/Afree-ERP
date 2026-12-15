<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveRequest;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Cancel a pending or approved request and reconcile its balance atomically. */
final class CancelLeaveRequest
{
    public function handle(string $requestId, LeaveActor $actor, ?string $note = null): void
    {
        DB::transaction(function () use ($requestId, $actor, $note): void {
            $row = DB::table('hr_leave_requests')->where('organization_id', $actor->organizationId)
                ->where('id', $requestId)->lockForUpdate()->first();
            if ($row === null) {
                throw LeaveApplicationException::requestNotFound();
            }

            $startsOn = new DateTimeImmutable((string) $row->starts_on);
            if ($row->status === 'approved' && $startsOn <= new DateTimeImmutable('today')) {
                throw \Afree\Hr\Domain\Leave\LeaveException::invalidTransition('approved', 'cancelled');
            }
            $balanceRow = DB::table('hr_leave_balances')
                ->where('organization_id', $actor->organizationId)
                ->where('employee_id', $row->employee_id)
                ->where('leave_type_id', $row->leave_type_id)
                ->where('year', (int) $startsOn->format('Y'))
                ->lockForUpdate()->first();
            if ($balanceRow === null) {
                throw LeaveApplicationException::balanceMissing();
            }

            $balance = new LeaveBalance((string) $row->employee_id, (int) $balanceRow->available_days, (int) $balanceRow->pending_days);
            $request = LeaveRequest::restore(
                (string) $row->employee_id,
                $startsOn,
                new DateTimeImmutable((string) $row->ends_on),
                (int) $row->days,
                (string) $row->status,
            );
            $request->cancel($balance);

            DB::table('hr_leave_balances')->where('id', $balanceRow->id)->update([
                'available_days' => $balance->available(), 'pending_days' => $balance->pending(),
                'updated_by' => $actor->userId, 'updated_at' => now(),
            ]);
            DB::table('hr_leave_requests')->where('id', $requestId)->update([
                'status' => 'cancelled', 'decided_by_user_id' => $actor->userId,
                'decided_at' => now(), 'decision_note' => $note,
                'updated_by' => $actor->userId, 'updated_at' => now(),
            ]);
            LeaveHistory::record(
                $actor, $requestId, (string) $row->employee_id, (string) $row->leave_type_id,
                (int) $startsOn->format('Y'), 'cancelled', (string) $row->status, 'cancelled', $balance, $note,
            );
        });
    }
}
