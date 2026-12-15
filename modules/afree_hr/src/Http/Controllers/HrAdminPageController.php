<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Security\AttendanceGate;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class HrAdminPageController
{
    private const PERMISSIONS = [
        'employees.read' => 'hr.employee.read',
        'employees.create' => 'hr.employee.create',
        'employees.update' => 'hr.employee.update',
        'employees.delete' => 'hr.employee.terminate',
        'employees.rehire' => 'hr.employee.rehire',
        'positions.read' => 'hr.position.read',
        'positions.create' => 'hr.position.create',
        'positions.update' => 'hr.position.update',
        'positions.delete' => 'hr.position.delete',
        'contracts.read' => 'hr.contract.read',
        'contracts.create' => 'hr.contract.create',
        'contracts.update' => 'hr.contract.update',
        'contracts.delete' => 'hr.contract.delete',
        'contracts.read_document' => 'hr.contract.read_document',
        'contracts.upload_document' => 'hr.contract.upload_document',
        'departments.read' => 'hr.department.read',
        'departments.create' => 'hr.department.create',
        'departments.update' => 'hr.department.update',
        'departments.delete' => 'hr.department.delete',
        'teams.read' => 'hr.team.read',
        'teams.create' => 'hr.team.create',
        'teams.update' => 'hr.team.update',
        'teams.delete' => 'hr.team.delete',
        'teamMembers.read' => 'hr.team_member.read',
        'teamMembers.add' => 'hr.team_member.add',
        'teamMembers.remove' => 'hr.team_member.remove',
        'leaveTypes.read' => 'hr.leave_type.read',
        'leaveTypes.create' => 'hr.leave_type.create',
        'leaveTypes.update' => 'hr.leave_type.update',
        'leaveTypes.delete' => 'hr.leave_type.update',
        'balances.read' => 'hr.leave_balance.read',
        'balances.create' => 'hr.leave_balance.manage',
        'balances.update' => 'hr.leave_balance.manage',
        'balances.delete' => 'hr.leave_balance.manage',
        'leaves.read' => 'hr.leave.read',
        'leaves.create' => 'hr.leave.request',
        'leaves.update' => 'hr.leave.update',
        'leaves.delete' => 'hr.leave.cancel',
        'leaves.approve' => 'hr.leave.approve',
        'leaves.history' => 'hr.leave.history',
    ];

    public function index(Request $request, HrGate $gate, AttendanceGate $attendance): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        $capabilities = [];
        foreach (self::PERMISSIONS as $key => $permission) {
            $capabilities[$key] = $gate->allows($userId, $organizationId, $permission);
        }
        $capabilities['attendance.read'] = $attendance->allows($userId, $organizationId, AttendanceGate::READ);
        $capabilities['attendance.write'] = $attendance->allows($userId, $organizationId, AttendanceGate::WRITE);
        $capabilities['attendance.correct'] = $attendance->grants($userId, $organizationId, AttendanceGate::CORRECT);

        abort_unless(in_array(true, $capabilities, true), 403);

        return view('hr::admin.index', ['capabilities' => $capabilities]);
    }
}
