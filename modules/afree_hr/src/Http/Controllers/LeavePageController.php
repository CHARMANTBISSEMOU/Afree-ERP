<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Infrastructure\Models\LeaveBalance;
use Afree\Hr\Infrastructure\Models\LeaveRequest;
use Afree\Hr\Infrastructure\Models\LeaveType;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;

final class LeavePageController
{
    public function __construct(
        private readonly HrGate $gate,
        private readonly EmployeeLookup $employees,
    ) {}

    public function index(Request $request)
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'hr.leave.read'), 403);
        $employeeId = $this->employees->employeeIdForUser((int) $request->user()->id, $organizationId);
        abort_if($employeeId === null, 403, 'Aucun dossier RH associé à ce compte.');

        $requests = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->where('employee_id', $employeeId)
            ->latest()
            ->paginate(20);

        return view('hr::leave.index', [
            'requests' => $requests,
            'types' => LeaveType::query()
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'balances' => LeaveBalance::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $employeeId)
                ->where('year', now()->year)
                ->get(),
        ]);
    }
}
