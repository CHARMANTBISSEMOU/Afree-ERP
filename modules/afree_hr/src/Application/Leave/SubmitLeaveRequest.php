<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest;
use Afree\Hr\Domain\Leave\WorkingDays;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cas d'usage : demander un congé.
 * Une seule transaction. Le solde est verrouillé (SELECT ... FOR UPDATE) : deux demandes
 * simultanées ne peuvent pas dépenser deux fois le même solde.
 * Le solde est rattaché à l'année de début de la demande.
 */
final class SubmitLeaveRequest
{
    /**
     * @throws LeaveException règle métier violée (période, solde, chevauchement)
     */
    public function handle(SubmitLeaveInput $input, LeaveActor $actor): string
    {
        return DB::transaction(function () use ($input, $actor): string {
            $leaveType = DB::table('hr_leave_types')
                ->where('organization_id', $actor->organizationId)
                ->where('id', $input->leaveTypeId)
                ->where('status', 'active')
                ->first();

            if ($leaveType === null) {
                throw LeaveException::inactiveType();
            }

            $balanceRow = DB::table('hr_leave_balances')
                ->where('organization_id', $actor->organizationId)
                ->where('employee_id', $input->employeeId)
                ->where('leave_type_id', $input->leaveTypeId)
                ->where('year', (int) $input->from->format('Y'))
                ->lockForUpdate()
                ->first();

            if ($balanceRow === null) {
                throw LeaveException::insufficientBalance(0, WorkingDays::between($input->from, $input->to));
            }

            $balance = new LeaveBalance(
                $input->employeeId,
                (int) $balanceRow->available_days,
                (int) $balanceRow->pending_days,
            );

            $request = LeaveRequest::submit(
                $input->employeeId,
                $input->from,
                $input->to,
                $balance,
                $this->activeRequestsOverlapping($actor->organizationId, $input),
            );

            $requiresApproval = (bool) $leaveType->requires_approval;
            if (! $requiresApproval) {
                $request->approve($balance);
            }

            DB::table('hr_leave_balances')->where('id', $balanceRow->id)->update([
                'available_days' => $balance->available(),
                'pending_days' => $balance->pending(),
                'updated_by' => $actor->userId,
                'updated_at' => now(),
            ]);

            $id = Str::uuid7()->toString();
            DB::table('hr_leave_requests')->insert([
                'id' => $id,
                'organization_id' => $actor->organizationId,
                'employee_id' => $input->employeeId,
                'leave_type_id' => $input->leaveTypeId,
                'starts_on' => $input->from->format('Y-m-d'),
                'ends_on' => $input->to->format('Y-m-d'),
                'days' => $request->days,
                'status' => $request->status(),
                'reason' => $input->reason,
                'decided_by_user_id' => $requiresApproval ? null : $actor->userId,
                'decided_at' => $requiresApproval ? null : now(),
                'created_by' => $actor->userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            LeaveHistory::record(
                $actor, $id, $input->employeeId, $input->leaveTypeId, (int) $input->from->format('Y'),
                $requiresApproval ? 'requested' : 'auto_approved', null, $request->status(), $balance, $input->reason,
            );

            return $id;
        });
    }

    /** @return list<LeaveRequest> */
    private function activeRequestsOverlapping(string $organizationId, SubmitLeaveInput $input): array
    {
        $rows = DB::table('hr_leave_requests')
            ->where('organization_id', $organizationId)
            ->where('employee_id', $input->employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<=', $input->to->format('Y-m-d'))
            ->where('ends_on', '>=', $input->from->format('Y-m-d'))
            ->get();

        $requests = [];
        foreach ($rows as $row) {
            $requests[] = LeaveRequest::restore(
                (string) $row->employee_id,
                new DateTimeImmutable((string) $row->starts_on),
                new DateTimeImmutable((string) $row->ends_on),
                (int) $row->days,
                (string) $row->status,
            );
        }

        return $requests;
    }
}
