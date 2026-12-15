<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Modify pending requests while keeping leave balances and history in one transaction. */
final class ReviseLeaveRequest
{
    public function handle(
        string $requestId,
        LeaveActor $actor,
        DateTimeImmutable $startsOn,
        DateTimeImmutable $endsOn,
        ?string $reason,
    ): void {
        DB::transaction(function () use ($requestId, $actor, $startsOn, $endsOn, $reason): void {
            $row = DB::table('hr_leave_requests')->where('organization_id', $actor->organizationId)
                ->where('id', $requestId)->lockForUpdate()->first();
            if ($row === null) {
                throw LeaveApplicationException::requestNotFound();
            }
            if ($row->status !== 'pending') {
                throw LeaveException::invalidTransition((string) $row->status, 'updated');
            }

            $oldYear = (int) substr((string) $row->starts_on, 0, 4);
            $newYear = (int) $startsOn->format('Y');
            $years = array_values(array_unique([$oldYear, $newYear]));
            sort($years);
            $balanceRows = DB::table('hr_leave_balances')
                ->where('organization_id', $actor->organizationId)
                ->where('employee_id', $row->employee_id)
                ->where('leave_type_id', $row->leave_type_id)
                ->whereIn('year', $years)
                ->orderBy('year')
                ->lockForUpdate()
                ->get()
                ->keyBy('year');

            $oldRow = $balanceRows->get($oldYear);
            $newRow = $balanceRows->get($newYear);
            if ($oldRow === null || $newRow === null) {
                throw LeaveApplicationException::balanceMissing();
            }

            $oldBalance = new LeaveBalance((string) $row->employee_id, (int) $oldRow->available_days, (int) $oldRow->pending_days);
            $oldBalance->release((int) $row->days);
            $newBalance = $oldYear === $newYear
                ? $oldBalance
                : new LeaveBalance((string) $row->employee_id, (int) $newRow->available_days, (int) $newRow->pending_days);

            $revised = LeaveRequest::submit(
                (string) $row->employee_id,
                $startsOn,
                $endsOn,
                $newBalance,
                $this->activeRequestsOverlapping($actor->organizationId, (string) $row->employee_id, $startsOn, $endsOn, $requestId),
            );

            DB::table('hr_leave_balances')->where('id', $oldRow->id)->update([
                'pending_days' => $oldBalance->pending(), 'updated_by' => $actor->userId, 'updated_at' => now(),
            ]);
            if ($oldYear !== $newYear) {
                DB::table('hr_leave_balances')->where('id', $newRow->id)->update([
                    'pending_days' => $newBalance->pending(), 'updated_by' => $actor->userId, 'updated_at' => now(),
                ]);
            }
            DB::table('hr_leave_requests')->where('id', $requestId)->update([
                'starts_on' => $startsOn->format('Y-m-d'),
                'ends_on' => $endsOn->format('Y-m-d'),
                'days' => $revised->days,
                'reason' => $reason,
                'updated_by' => $actor->userId,
                'updated_at' => now(),
            ]);

            if ($oldYear !== $newYear) {
                LeaveHistory::record($actor, $requestId, (string) $row->employee_id, (string) $row->leave_type_id,
                    $oldYear, 'updated', 'pending', 'pending', $oldBalance, $reason);
            }
            LeaveHistory::record($actor, $requestId, (string) $row->employee_id, (string) $row->leave_type_id,
                $newYear, 'updated', 'pending', 'pending', $newBalance, $reason);
        });
    }

    /** @return list<LeaveRequest> */
    private function activeRequestsOverlapping(
        string $organizationId,
        string $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $exceptRequestId,
    ): array {
        $rows = DB::table('hr_leave_requests')->where('organization_id', $organizationId)
            ->where('employee_id', $employeeId)->where('id', '!=', $exceptRequestId)
            ->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<=', $to->format('Y-m-d'))
            ->where('ends_on', '>=', $from->format('Y-m-d'))->get();

        return $rows->map(static fn (object $request): LeaveRequest => LeaveRequest::restore(
            (string) $request->employee_id,
            new DateTimeImmutable((string) $request->starts_on),
            new DateTimeImmutable((string) $request->ends_on),
            (int) $request->days,
            (string) $request->status,
        ))->all();
    }
}
