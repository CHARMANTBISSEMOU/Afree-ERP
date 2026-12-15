<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Infrastructure\TeamEmployeeScope;
use Afree\Hr\Infrastructure\Models\LeaveBalance;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\LeaveRequest;
use Afree\Hr\Infrastructure\Models\LeaveType;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;

final class LeavePageController
{
    public function __construct(
        private readonly HrGate $gate,
        private readonly EmployeeLookup $employees,
        private readonly TeamEmployeeScope $scope,
    ) {}

    public function index(Request $request)
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        $canRead = $this->gate->allows($userId, $organizationId, 'hr.leave.read');
        $canApprove = $this->gate->allows($userId, $organizationId, 'hr.leave.approve');
        abort_unless($canRead || $canApprove, 403);
        $employeeId = $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId);
        $managedEmployeeIds = $canApprove
            ? $this->scope->managedEmployeeIds($userId, $organizationId)
            : [];
        abort_if($employeeId === null && $managedEmployeeIds === [], 403, 'Aucun dossier RH dans votre périmètre.');

        $requests = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            // A team lead may have no employee file: an empty list is not an invalid UUID.
            ->whereIn('employee_id', $employeeId === null ? [] : [$employeeId])
            ->latest()
            ->paginate(20);

        $managedRequests = $managedEmployeeIds === []
            ? collect()
            : LeaveRequest::query()
                ->where('organization_id', $organizationId)
                ->whereIn('employee_id', $managedEmployeeIds)
                ->where('status', 'pending')
                ->oldest()
                ->get();

        $managedEmployees = $managedEmployeeIds === []
            ? collect()
            : Employee::query()
                ->where('organization_id', $organizationId)
                ->whereIn('id', $managedEmployeeIds)
                ->get()
                ->keyBy('id');

        return view('hr::leave.index', [
            'requests' => $requests,
            'managedRequests' => $managedRequests,
            'managedEmployees' => $managedEmployees,
            'canReadHistory' => $this->gate->allows($userId, $organizationId, 'hr.leave.history'),
            'canSubmit' => $employeeId !== null
                && $this->gate->allows($userId, $organizationId, 'hr.leave.request'),
            'types' => LeaveType::query()
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'balances' => $employeeId === null ? collect() : LeaveBalance::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $employeeId)
                ->where('year', now()->year)
                ->get(),
        ]);
    }
}
