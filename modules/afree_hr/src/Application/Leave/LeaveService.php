<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Contracts\Events\LeaveApproved;
use Afree\Hr\Contracts\Events\LeaveRejected;
use Afree\Hr\Contracts\Events\LeaveRequested;
use Afree\Hr\Domain\Leave\LeaveBalance as DomainBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest as DomainRequest;
use Afree\Hr\Domain\Leave\WorkingDays;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\LeaveBalance;
use Afree\Hr\Infrastructure\Models\LeaveRequest;
use Afree\Hr\Infrastructure\Models\LeaveType;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LeaveService
{
    public function submit(
        string $organizationId,
        string $employeeId,
        string $leaveTypeId,
        string $from,
        string $to,
        ?string $reason,
        int $actorUserId,
    ): LeaveRequest {
        return DB::transaction(function () use (
            $organizationId,
            $employeeId,
            $leaveTypeId,
            $from,
            $to,
            $reason,
            $actorUserId,
        ): LeaveRequest {
            $employee = Employee::query()
                ->where('organization_id', $organizationId)
                ->whereKey($employeeId)
                ->lockForUpdate()
                ->first();
            if ($employee === null || ! $employee->isActive()) {
                throw LeaveException::wrongEmployeeBalance();
            }

            $type = LeaveType::query()
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->whereKey($leaveTypeId)
                ->lockForUpdate()
                ->first();
            if ($type === null) {
                throw LeaveException::wrongEmployeeBalance();
            }
            $requiresApproval = $type->requires_approval;

            $daysByYear = $this->daysByYear(new DateTimeImmutable($from), new DateTimeImmutable($to));
            $overlaps = LeaveRequest::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $employeeId)
                ->whereIn('status', ['pending', 'approved'])
                ->where('starts_on', '<=', $to)
                ->where('ends_on', '>=', $from)
                ->lockForUpdate()
                ->get();

            $existing = $overlaps->map(fn (LeaveRequest $row): DomainRequest => DomainRequest::restore(
                $row->employee_id,
                DateTimeImmutable::createFromInterface($row->starts_on),
                DateTimeImmutable::createFromInterface($row->ends_on),
                $row->days,
                $row->status,
            ))->all();

            $balanceRows = LeaveBalance::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $employeeId)
                ->where('leave_type_id', $leaveTypeId)
                ->whereIn('year', array_keys($daysByYear))
                ->orderBy('year')
                ->lockForUpdate()
                ->get()
                ->keyBy('year');
            foreach ($daysByYear as $year => $days) {
                if (! $balanceRows->has($year)) {
                    throw LeaveException::insufficientBalance(0, $days);
                }
            }

            $domainBalance = new DomainBalance(
                $employeeId,
                $balanceRows->sum('available_days'),
                $balanceRows->sum('pending_days'),
            );
            $start = new DateTimeImmutable($from);
            $end = new DateTimeImmutable($to);
            $domainRequest = DomainRequest::submit($employeeId, $start, $end, $domainBalance, $existing);

            $request = LeaveRequest::create([
                'id' => (string) Str::uuid(),
                'organization_id' => $organizationId,
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'starts_on' => $from,
                'ends_on' => $to,
                'days' => $domainRequest->days,
                'status' => $requiresApproval ? 'pending' : 'approved',
                'reason' => $reason,
                'decided_by_user_id' => $requiresApproval ? null : $actorUserId,
                'decided_at' => $requiresApproval ? null : now(),
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);
            foreach ($daysByYear as $year => $days) {
                /** @var LeaveBalance $balanceRow */
                $balanceRow = $balanceRows->get($year);
                $yearBalance = new DomainBalance($employeeId, $balanceRow->available_days, $balanceRow->pending_days);
                $yearBalance->reserve($days);
                if (! $requiresApproval) {
                    $yearBalance->commit($days);
                }
                $balanceRow->update([
                    'available_days' => $requiresApproval
                        ? $balanceRow->available_days
                        : $balanceRow->available_days - $days,
                    'pending_days' => $requiresApproval
                        ? $balanceRow->pending_days + $days
                        : $balanceRow->pending_days,
                    'updated_by' => $actorUserId,
                ]);
                $this->history(
                    $request,
                    $requiresApproval ? 'submitted' : 'auto_approved',
                    null,
                    $requiresApproval ? 'pending' : 'approved',
                    $balanceRow,
                    $actorUserId,
                    $reason,
                );
            }

            event(new LeaveRequested($organizationId, $request->id, $employeeId, $actorUserId));
            if (! $requiresApproval) {
                event(new LeaveApproved($organizationId, $request->id, $employeeId, $actorUserId));
            }

            return $request;
        }, 3);
    }

    public function decide(
        string $organizationId,
        string $requestId,
        bool $approve,
        ?string $note,
        int $actorUserId,
    ): LeaveRequest {
        if (! $approve && trim((string) $note) === '') {
            throw LeaveException::decisionNoteRequired();
        }

        return DB::transaction(function () use ($organizationId, $requestId, $approve, $note, $actorUserId): LeaveRequest {
            $request = LeaveRequest::query()
                ->where('organization_id', $organizationId)
                ->whereKey($requestId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($request->status !== 'pending') {
                throw LeaveException::invalidTransition($request->status, $approve ? 'approved' : 'rejected');
            }

            $daysByYear = $this->daysByYear(
                DateTimeImmutable::createFromInterface($request->starts_on),
                DateTimeImmutable::createFromInterface($request->ends_on),
            );
            $balanceRows = LeaveBalance::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $request->employee_id)
                ->where('leave_type_id', $request->leave_type_id)
                ->whereIn('year', array_keys($daysByYear))
                ->orderBy('year')
                ->lockForUpdate()
                ->get()
                ->keyBy('year');
            foreach ($daysByYear as $year => $days) {
                if (! $balanceRows->has($year)) {
                    throw LeaveException::insufficientBalance(0, $days);
                }
            }

            $domain = DomainRequest::restore(
                $request->employee_id,
                DateTimeImmutable::createFromInterface($request->starts_on),
                DateTimeImmutable::createFromInterface($request->ends_on),
                $request->days,
                $request->status,
            );
            $newStatus = $approve ? 'approved' : 'rejected';
            $domainBalance = new DomainBalance($request->employee_id, $request->days, $request->days);
            if ($approve) {
                $domain->approve($domainBalance);
            } else {
                $domain->reject(new DomainBalance($request->employee_id, $request->days, $request->days));
            }

            foreach ($daysByYear as $year => $days) {
                /** @var LeaveBalance $balanceRow */
                $balanceRow = $balanceRows->get($year);
                $balance = new DomainBalance(
                    $request->employee_id,
                    $balanceRow->available_days,
                    $balanceRow->pending_days,
                );
                if ($approve) {
                    $balance->commit($days);
                    $balanceRow->update([
                        'available_days' => $balanceRow->available_days - $days,
                        'pending_days' => $balanceRow->pending_days - $days,
                        'updated_by' => $actorUserId,
                    ]);
                } else {
                    $balance->release($days);
                    $balanceRow->update([
                        'pending_days' => $balanceRow->pending_days - $days,
                        'updated_by' => $actorUserId,
                    ]);
                }
                $this->history($request, $approve ? 'approved' : 'rejected', 'pending', $newStatus, $balanceRow, $actorUserId, $note);
            }

            $request->update([
                'status' => $newStatus,
                'decision_note' => $note,
                'decided_by_user_id' => $actorUserId,
                'decided_at' => now(),
                'updated_by' => $actorUserId,
            ]);
            event($approve
                ? new LeaveApproved($organizationId, $request->id, $request->employee_id, $actorUserId)
                : new LeaveRejected($organizationId, $request->id, $request->employee_id, $actorUserId, $note));

            return $request;
        }, 3);
    }

    private function history(
        LeaveRequest $request,
        string $changeType,
        ?string $previousStatus,
        string $newStatus,
        LeaveBalance $balance,
        int $actorUserId,
        ?string $note,
    ): void {
        DB::table('hr_leave_request_history')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->organization_id,
            'leave_request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'leave_type_id' => $request->leave_type_id,
            'balance_year' => $balance->year,
            'change_type' => $changeType,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'available_days_after' => $balance->available_days,
            'pending_days_after' => $balance->pending_days,
            'note' => $note,
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<int, int> */
    private function daysByYear(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($to < $from) {
            throw LeaveException::invalidPeriod();
        }

        $days = [];
        for ($year = (int) $from->format('Y'); $year <= (int) $to->format('Y'); $year++) {
            $yearStart = new DateTimeImmutable($year.'-01-01');
            $yearEnd = new DateTimeImmutable($year.'-12-31');
            $start = $from > $yearStart ? $from : $yearStart;
            $end = $to < $yearEnd ? $to : $yearEnd;
            $count = WorkingDays::between($start, $end);
            if ($count > 0) {
                $days[$year] = $count;
            }
        }

        if ($days === []) {
            throw LeaveException::noWorkingDays();
        }

        return $days;
    }
}
