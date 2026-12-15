<?php

declare(strict_types=1);
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Api\ApiProblemResponses;
use Afree\Hr\Http\Controllers\Api\ContractController;
use Afree\Hr\Http\Controllers\Api\ContractDocumentController;
use Afree\Hr\Http\Controllers\Api\EmployeeController;
use Afree\Hr\Http\Controllers\Api\JobPositionController;
use Afree\Hr\Http\Controllers\AttendanceController;
use Afree\Hr\Http\Controllers\AttendanceCorrectionController;
use Afree\Hr\Http\Controllers\DepartmentController;
use Afree\Hr\Http\Controllers\LeaveController;
use Afree\Hr\Http\Controllers\LeaveConfigurationController;
use Afree\Hr\Http\Controllers\TeamController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', RequireActiveOrganization::class.':afree.modules.afree_hr.read', RequireHrActive::class])->prefix('api/v1/hr')->name('api.hr.')->group(function (): void {
    Route::apiResource('employees', EmployeeController::class)->only(['index', 'show', 'store', 'update']);
    Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->whereUuid('employee')->name('employees.destroy');
    Route::post('employees/{employee}/terminate', [EmployeeController::class, 'terminate'])->name('employees.terminate');
    Route::post('employees/{employee}/rehire', [EmployeeController::class, 'rehire'])->name('employees.rehire');
    Route::apiResource('positions', JobPositionController::class)->only(['index', 'show', 'store', 'update']);
    Route::delete('positions/{position}', [JobPositionController::class, 'destroy'])->whereUuid('position')->name('positions.destroy');
    Route::apiResource('contracts', ContractController::class)->only(['index', 'show', 'store', 'update']);
    Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->whereUuid('contract')->name('contracts.destroy');
    Route::post('contracts/{contract}/document', [ContractDocumentController::class, 'upload'])->name('contracts.document.upload');
    Route::get('contracts/{contract}/document', [ContractDocumentController::class, 'download'])->name('contracts.document.download');
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/today', [AttendanceController::class, 'today'])->name('attendance.today');
    Route::get('attendance/{record}', [AttendanceController::class, 'show'])->whereUuid('record')->name('attendance.show');
    Route::patch('attendance/{record}', [AttendanceCorrectionController::class, 'correct'])->whereUuid('record')->name('attendance.correct');
    Route::get('attendance/{record}/corrections', [AttendanceCorrectionController::class, 'corrections'])->whereUuid('record')->name('attendance.corrections');
});

Route::middleware([
    ApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_hr.read',
    RequireHrActive::class,
])->prefix('api/v1/hr')->name('api.hr.')->group(function (): void {
    // Chaque contrôleur vérifie le droit précis de son opération (voir HrGate).
    Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
    Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::get('departments/{department}', [DepartmentController::class, 'show'])->name('departments.show');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
    Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::get('teams/{team}/members', [TeamController::class, 'members'])->whereUuid('team')->name('teams.members.index');
    Route::post('teams/{team}/members', [TeamController::class, 'addMember'])->whereUuid('team')->name('teams.members.store');
    Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember'])->whereUuid('team')->whereNumber('user')->name('teams.members.destroy');
    Route::get('teams/{team}', [TeamController::class, 'show'])->whereUuid('team')->name('teams.show');
    Route::put('teams/{team}', [TeamController::class, 'update'])->whereUuid('team')->name('teams.update');
    Route::patch('teams/{team}', [TeamController::class, 'update'])->whereUuid('team')->name('teams.patch');
    Route::delete('teams/{team}', [TeamController::class, 'destroy'])->whereUuid('team')->name('teams.destroy');

    Route::get('leave-types', [LeaveConfigurationController::class, 'indexTypes'])->name('leave-types.index');
    Route::post('leave-types', [LeaveConfigurationController::class, 'storeType'])->name('leave-types.store');
    Route::put('leave-types/{leaveType}', [LeaveConfigurationController::class, 'updateType'])->whereUuid('leaveType')->name('leave-types.update');
    Route::patch('leave-types/{leaveType}', [LeaveConfigurationController::class, 'updateType'])->whereUuid('leaveType')->name('leave-types.patch');
    Route::get('leave-types/{leaveType}', [LeaveConfigurationController::class, 'showType'])->whereUuid('leaveType')->name('leave-types.show');
    Route::delete('leave-types/{leaveType}', [LeaveConfigurationController::class, 'destroyType'])->whereUuid('leaveType')->name('leave-types.destroy');
    Route::get('leave-balances', [LeaveConfigurationController::class, 'indexBalances'])->name('leave-balances.index');
    Route::put('leave-balances', [LeaveConfigurationController::class, 'saveBalance'])->name('leave-balances.save');
    Route::get('leave-balances/{balance}', [LeaveConfigurationController::class, 'showBalance'])->whereUuid('balance')->name('leave-balances.show');
    Route::delete('leave-balances/{balance}', [LeaveConfigurationController::class, 'destroyBalance'])->whereUuid('balance')->name('leave-balances.destroy');

    Route::get('leaves', [LeaveController::class, 'index'])->name('leaves.index');
    Route::post('leaves', [LeaveController::class, 'store'])->name('leaves.store');
    Route::get('leaves/{leaveRequest}', [LeaveController::class, 'show'])->whereUuid('leaveRequest')->name('leaves.show');
    Route::patch('leaves/{leaveRequest}', [LeaveController::class, 'update'])->whereUuid('leaveRequest')->name('leaves.update');
    Route::delete('leaves/{leaveRequest}', [LeaveController::class, 'destroy'])->whereUuid('leaveRequest')->name('leaves.destroy');
    Route::post('leaves/{leaveRequest}/approve', [LeaveController::class, 'approve'])->whereUuid('leaveRequest')->name('leaves.approve');
    Route::post('leaves/{leaveRequest}/reject', [LeaveController::class, 'reject'])->whereUuid('leaveRequest')->name('leaves.reject');
    Route::get('leaves/{leaveRequest}/history', [LeaveController::class, 'history'])->whereUuid('leaveRequest')->name('leaves.history');
});
