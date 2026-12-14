<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Application\Leave\LeaveService;
use Afree\Hr\Contracts\Services\LeaveScope;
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
        private readonly LeaveService $service,
        private readonly LeaveScope $scope,
        private readonly EmployeeLookup $employees,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.read'), 403);
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $employeeId = $request->query('employee_id');
        $query = LeaveRequest::query()->where('organization_id', $organizationId);
        if (is_string($employeeId) && $employeeId !== '') {
            abort_unless(
                $this->scope->managesEmployee((int) $request->user()->id, $organizationId, $employeeId)
                || $this->canReadOwn($request, $organizationId, $employeeId),
                403,
            );
            $query->where('employee_id', $employeeId);
        } else {
            $ownEmployeeId = $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId);
            $visibleEmployeeIds = array_values(array_unique(array_filter([
                $ownEmployeeId,
                ...$this->scope->managedEmployeeIds((int) $request->user()->id, $organizationId),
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
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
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
            && ! $this->scope->managesEmployee((int) $request->user()->id, $organizationId, $employeeId)) {
            abort(403, 'Hors du périmètre de gestion.');
        }

        try {
            $leave = $this->service->submit(
                $organizationId,
                $employeeId,
                $data['leave_type_id'],
                $data['starts_on'],
                $data['ends_on'],
                $data['reason'] ?? null,
                (int) $request->user()->id,
            );
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        if (! $request->expectsJson()) {
            return redirect()->route('hr.leaves.index')->with('status', __('hr::hr.leaves.submitted'));
        }

        return response()->json(['data' => $leave], 201);
    }

    public function approve(Request $request, string $leaveRequest): JsonResponse|RedirectResponse
    {
        return $this->decide($request, $leaveRequest, true);
    }

    public function reject(Request $request, string $leaveRequest): JsonResponse|RedirectResponse
    {
        return $this->decide($request, $leaveRequest, false);
    }

    public function history(Request $request, string $leaveRequest): JsonResponse
    {
        $organizationId = $this->organization($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.history'), 403);
        $leave = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->whereKey($leaveRequest)
            ->firstOrFail();
        abort_unless(
            $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId) === $leave->employee_id
            || $this->scope->managesEmployee((int) $request->user()->id, $organizationId, $leave->employee_id),
            403,
        );

        return response()->json(['data' => DB::table('hr_leave_request_history')
            ->where('organization_id', $organizationId)
            ->where('leave_request_id', $leave->id)
            ->orderBy('created_at')
            ->get()]);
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
                $this->scope->managesEmployee((int) $request->user()->id, $organizationId, $leave->employee_id),
                403,
            );
            $leave = $this->service->decide(
                $organizationId,
                $leaveRequestId,
                $approve,
                $data['decision_note'] ?? null,
                (int) $request->user()->id,
            );
        } catch (ModelNotFoundException) {
            abort(404, 'Demande introuvable.');
        } catch (LeaveException $exception) {
            return $this->problem($request, $exception->getMessage(), 422, $exception->errorCode);
        }

        if (! $request->expectsJson()) {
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

    private function problem(Request $request, string $title, int $status, string $code): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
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
