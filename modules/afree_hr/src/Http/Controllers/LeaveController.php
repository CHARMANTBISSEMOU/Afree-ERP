<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Application\Leave\DecideLeaveRequest;
use Afree\Hr\Application\Leave\CancelLeaveRequest;
use Afree\Hr\Application\Leave\LeaveActor;
use Afree\Hr\Application\Leave\LeaveApplicationException;
use Afree\Hr\Application\Leave\SubmitLeaveInput;
use Afree\Hr\Application\Leave\SubmitLeaveRequest;
use Afree\Hr\Application\Leave\ReviseLeaveRequest;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Afree\Hr\Infrastructure\TeamEmployeeScope;
use Afree\Hr\Domain\Leave\LeaveException;
use Afree\Hr\Infrastructure\Models\LeaveRequest;
use Afree\Hr\Security\HrGate;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

final class LeaveController
{
    public function __construct(
        private readonly HrGate $gate,
        private readonly SubmitLeaveRequest $submitLeave,
        private readonly DecideLeaveRequest $decideLeave,
        private readonly ReviseLeaveRequest $reviseLeave,
        private readonly CancelLeaveRequest $cancelLeave,
        private readonly TeamEmployeeScope $scope,
        private readonly EmployeeLookup $employees,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.read'), 403);
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $manager = $this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.approve');
        $request->validate(['employee_id' => ['sometimes', 'nullable', 'uuid']]);
        $employeeId = $request->query('employee_id');
        $query = LeaveRequest::query()->where('organization_id', $organizationId);
        if (is_string($employeeId) && $employeeId !== '') {
            abort_unless(
                ($manager && $this->scope->manages((int) $request->user()->id, $organizationId, $employeeId))
                || $this->canReadOwn($request, $organizationId, $employeeId),
                403,
            );
            $query->where('employee_id', $employeeId);
        } else {
            $ownEmployeeId = $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId);
            $visibleEmployeeIds = array_values(array_unique(array_filter([
                $ownEmployeeId,
                ...($manager ? $this->scope->managedEmployeeIds((int) $request->user()->id, $organizationId) : []),
            ])));
            abort_if($visibleEmployeeIds === [], 403, 'Aucun dossier RH dans votre périmètre.');
            $query->whereIn('employee_id', $visibleEmployeeIds);
        }

        return response()->json(['data' => $query->latest()->paginate((int) $request->integer('per_page', 20))]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.request'), 403);

        $data = $request->validate([
            'employee_id' => ['nullable', 'uuid'],
            'leave_type_id' => ['required', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $employeeId = $data['employee_id'] ?? $this->employees->employeeIdForUser(
            (int) $request->user()->id,
            $organizationId,
        );
        if ($employeeId === null) {
            return $this->problem($request, 'Aucun dossier RH n\'est associé à ce compte.', 403, 'hr.leave.no_employee');
        }
        if (isset($data['employee_id']) && ! $this->employees->existsInOrganization($employeeId, $organizationId)) {
            abort(404, 'Dossier employé introuvable.');
        }
        if (isset($data['employee_id'])
            && $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId) !== $employeeId
            && (! $this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.approve')
                || ! $this->scope->manages((int) $request->user()->id, $organizationId, $employeeId))) {
            abort(403, 'Hors du périmètre de gestion.');
        }

        try {
            $activeType = DB::table('hr_leave_types')->where('organization_id', $organizationId)
                ->where('id', $data['leave_type_id'])->where('status', 'active')->exists();
            if (! $activeType) {
                return $this->problem($request, 'Ce type de congé n’est pas disponible.', 422, 'hr.leave.inactive_type');
            }
            $id = $this->submitLeave->handle(new SubmitLeaveInput(
                $employeeId, $data['leave_type_id'],
                new DateTimeImmutable($data['starts_on']), new DateTimeImmutable($data['ends_on']),
                $data['reason'] ?? null,
            ), new LeaveActor((int) $request->user()->id, $organizationId));
            $leave = LeaveRequest::query()->where('organization_id', $organizationId)->whereKey($id)->firstOrFail();
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        if (! $request->expectsJson() && ! $request->routeIs('api.hr.*')) {
            return redirect()->route('hr.leaves.index')->with(
                'status',
                __($leave->status === 'approved' ? 'hr::hr.leaves.approved' : 'hr::hr.leaves.submitted'),
            );
        }

        return response()->json(['data' => $leave], 201);
    }

    public function show(Request $request, string $leaveRequest): JsonResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.read'), 403);
        $leave = LeaveRequest::query()->where('organization_id', $organizationId)->whereKey($leaveRequest)->firstOrFail();
        abort_unless($this->canAccessRequest($request, $organizationId, $leave->employee_id), 403);

        return response()->json(['data' => $leave]);
    }

    public function update(Request $request, string $leaveRequest): JsonResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.update'), 403);
        $leave = LeaveRequest::query()->where('organization_id', $organizationId)->whereKey($leaveRequest)->firstOrFail();
        abort_unless($this->canChangeRequest($request, $organizationId, $leave->employee_id), 403);
        $data = $request->validate([
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $startsOn = new DateTimeImmutable($data['starts_on'] ?? $leave->starts_on->format('Y-m-d'));
        $endsOn = new DateTimeImmutable($data['ends_on'] ?? $leave->ends_on->format('Y-m-d'));

        try {
            $this->reviseLeave->handle(
                $leaveRequest,
                new LeaveActor((int) $request->user()->id, $organizationId),
                $startsOn,
                $endsOn,
                array_key_exists('reason', $data) ? $data['reason'] : $leave->reason,
            );
        } catch (LeaveApplicationException $exception) {
            $status = $exception->errorCode === 'hr.leave.request_not_found' ? 404 : 422;

            return $this->problem($request, $exception->getMessage(), $status, $exception->errorCode);
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        return response()->json(['data' => $leave->fresh()]);
    }

    public function destroy(Request $request, string $leaveRequest): JsonResponse|RedirectResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.cancel'), 403);
        $leave = LeaveRequest::query()->where('organization_id', $organizationId)->whereKey($leaveRequest)->firstOrFail();
        abort_unless($this->canChangeRequest($request, $organizationId, $leave->employee_id), 403);
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->cancelLeave->handle(
                $leaveRequest,
                new LeaveActor((int) $request->user()->id, $organizationId),
                $data['decision_note'] ?? null,
            );
        } catch (LeaveApplicationException $exception) {
            $status = $exception->errorCode === 'hr.leave.request_not_found' ? 404 : 422;

            return $this->problem($request, $exception->getMessage(), $status, $exception->errorCode);
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        if (! $request->expectsJson() && ! $request->routeIs('api.hr.*')) {
            return redirect()->route('hr.leaves.index')->with('status', __('hr::hr.leaves.cancelled'));
        }

        return response()->json([], 204);
    }

    public function approve(Request $request, string $leaveRequest): JsonResponse|RedirectResponse
    {
        return $this->decide($request, $leaveRequest, true);
    }

    public function reject(Request $request, string $leaveRequest): JsonResponse|RedirectResponse
    {
        return $this->decide($request, $leaveRequest, false);
    }

    public function history(Request $request, string $leaveRequest): JsonResponse|View
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.history'), 403);
        $leave = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->whereKey($leaveRequest)
            ->firstOrFail();
        abort_unless(
            $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId) === $leave->employee_id
            || ($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.approve')
                && $this->scope->manages((int) $request->user()->id, $organizationId, $leave->employee_id)),
            403,
        );

        $history = DB::table('hr_leave_request_history')
            ->where('organization_id', $organizationId)
            ->where('leave_request_id', $leave->id)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $request->routeIs('api.hr.*')
            ? response()->json(['data' => $history])
            : view('hr::leave.history', ['history' => $history]);
    }

    private function decide(Request $request, string $leaveRequestId, bool $approve): JsonResponse|RedirectResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.approve'), 403);

        $data = $request->validate([
            'decision_note' => [$approve ? 'nullable' : 'required', 'string', 'max:2000'],
        ]);

        try {
            $leave = LeaveRequest::query()
                ->where('organization_id', $organizationId)
                ->whereKey($leaveRequestId)
                ->firstOrFail();
            abort_unless(
                $this->scope->manages((int) $request->user()->id, $organizationId, $leave->employee_id),
                403,
            );
            $actor = new LeaveActor((int) $request->user()->id, $organizationId);
            if ($approve) {
                $this->decideLeave->approve($leaveRequestId, $actor, $data['decision_note'] ?? null);
            } else {
                $this->decideLeave->reject($leaveRequestId, $actor, $data['decision_note']);
            }
            $leave->refresh();
        } catch (LeaveApplicationException $exception) {
            $status = match ($exception->errorCode) {
                'hr.leave.request_not_found' => 404,
                'hr.leave.forbidden_scope' => 403,
                default => 422,
            };

            return $this->problem($request, $exception->getMessage(), $status, $exception->errorCode);
        } catch (ModelNotFoundException) {
            abort(404, 'Demande introuvable.');
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        if (! $request->expectsJson() && ! $request->routeIs('api.hr.*')) {
            return redirect()->route('hr.leaves.index')->with('status', __(
                $approve ? 'hr::hr.leaves.approved' : 'hr::hr.leaves.rejected',
            ));
        }

        return response()->json(['data' => $leave]);
    }

    private function organization(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId) && $organizationId !== '', 403);

        return $organizationId;
    }

    private function canReadOwn(Request $request, string $organizationId, string $employeeId): bool
    {
        return $this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.read')
            && $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId) === $employeeId;
    }

    private function canAccessRequest(Request $request, string $organizationId, string $employeeId): bool
    {
        return $this->canReadOwn($request, $organizationId, $employeeId)
            || $this->canManageRequest($request, $organizationId, $employeeId);
    }

    private function canManageRequest(Request $request, string $organizationId, string $employeeId): bool
    {
        $userId = (int) $request->user()->id;

        return $this->gate->allows($userId, $organizationId, 'hr.leave.approve')
            && $this->scope->manages($userId, $organizationId, $employeeId);
    }

    private function canChangeRequest(Request $request, string $organizationId, string $employeeId): bool
    {
        return $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId) === $employeeId
            || $this->canManageRequest($request, $organizationId, $employeeId);
    }

    private function problem(Request $request, string $title, int $status, string $code): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson() && ! $request->routeIs('api.hr.*')) {
            return back()->withInput()->withErrors(['leave' => $title]);
        }

        return response()->json([
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'code' => $code,
        ], $status)->header('Content-Type', 'application/problem+json');
    }
}
