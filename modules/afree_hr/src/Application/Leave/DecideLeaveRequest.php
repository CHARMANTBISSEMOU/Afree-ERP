<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Domain\Leave\LeaveRequest;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cas d'usage : approuver ou refuser une demande de congé.
 * Le responsable doit gérer l'équipe de l'employé : la permission seule ne suffit pas.
 * La demande et le solde sont verrouillés pendant la décision.
 */
final class DecideLeaveRequest
{
    public function __construct(private readonly EmployeeScope $scope) {}

    /**
     * @throws LeaveApplicationException demande introuvable, hors périmètre ou sans solde
     * @throws LeaveException            demande déjà décidée
     */
    public function approve(string $requestId, LeaveActor $actor, ?string $note = null): void
    {
        $this->decide($requestId, $actor, true, $note);
    }

    /**
     * @throws LeaveApplicationException demande introuvable, hors périmètre ou sans solde
     * @throws LeaveException            demande déjà décidée
     */
    public function reject(string $requestId, LeaveActor $actor, ?string $note = null): void
    {
        $this->decide($requestId, $actor, false, $note);
    }

    private function decide(string $requestId, LeaveActor $actor, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($requestId, $actor, $approve, $note): void {
            $row = DB::table('hr_leave_requests')
                ->where('id', $requestId)
                ->where('organization_id', $actor->organizationId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw LeaveApplicationException::requestNotFound();
            }
            if (! $this->scope->manages($actor->userId, $actor->organizationId, (string) $row->employee_id)) {
                throw LeaveApplicationException::forbiddenScope();
            }

            $from = new DateTimeImmutable((string) $row->starts_on);
            $balanceRow = DB::table('hr_leave_balances')
                ->where('organization_id', $actor->organizationId)
                ->where('employee_id', $row->employee_id)
                ->where('leave_type_id', $row->leave_type_id)
                ->where('year', (int) $from->format('Y'))
                ->lockForUpdate()
                ->first();

            if ($balanceRow === null) {
                throw LeaveApplicationException::balanceMissing();
            }

            $balance = new LeaveBalance(
                (string) $row->employee_id,
                (int) $balanceRow->available_days,
                (int) $balanceRow->pending_days,
            );
            $request = LeaveRequest::restore(
                (string) $row->employee_id,
                $from,
                new DateTimeImmutable((string) $row->ends_on),
                (int) $row->days,
                (string) $row->status,
            );

            $approve ? $request->approve($balance) : $request->reject($balance);

            DB::table('hr_leave_balances')->where('id', $balanceRow->id)->update([
                'available_days' => $balance->available(),
                'pending_days' => $balance->pending(),
                'updated_by' => $actor->userId,
                'updated_at' => now(),
            ]);
            DB::table('hr_leave_requests')->where('id', $requestId)->update([
                'status' => $request->status(),
                'decided_by_user_id' => $actor->userId,
                'decided_at' => now(),
                'decision_note' => $note,
                'updated_by' => $actor->userId,
                'updated_at' => now(),
            ]);
            LeaveHistory::record(
                $actor, $requestId, (string) $row->employee_id, (string) $row->leave_type_id, (int) $from->format('Y'),
                $approve ? 'approved' : 'rejected', (string) $row->status, $request->status(), $balance, $note,
            );
        });
    }
}