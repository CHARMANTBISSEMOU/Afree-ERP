<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Api\ApiProblemResponses;
use Afree\Hr\Http\Controllers\Api\ContractController;
use Afree\Hr\Http\Controllers\Api\ContractDocumentController;
use Afree\Hr\Http\Controllers\Api\EmployeeController;
use Afree\Hr\Http\Controllers\Api\JobPositionController;
use Afree\Hr\Http\Controllers\AttendanceController;
use Afree\Hr\Http\Controllers\DepartmentController;
use Afree\Hr\Http\Controllers\LeaveController;
use Afree\Hr\Http\Controllers\TeamController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    ApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_hr.read',
    RequireHrActive::class,
])->prefix('api/v1/hr')->name('api.hr.')->group(function (): void {
    Route::apiResource('employees', EmployeeController::class)->only(['index', 'show', 'store', 'update']);
    Route::post('employees/{employee}/terminate', [EmployeeController::class, 'terminate'])->name('employees.terminate');
    Route::post('employees/{employee}/rehire', [EmployeeController::class, 'rehire'])->name('employees.rehire');
    Route::apiResource('positions', JobPositionController::class)->only(['index', 'store', 'update']);
    Route::apiResource('contracts', ContractController::class)->only(['index', 'show', 'store', 'update']);
    Route::post('contracts/{contract}/document', [ContractDocumentController::class, 'upload'])->name('contracts.document.upload');
    Route::get('contracts/{contract}/document', [ContractDocumentController::class, 'download'])->name('contracts.document.download');
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
    Route::get('attendance/today', [AttendanceController::class, 'today'])->name('attendance.today');

    Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
    Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::get('departments/{department}', [DepartmentController::class, 'show'])->name('departments.show');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
    Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::get('teams/{team}', [TeamController::class, 'show'])->name('teams.show');
    Route::put('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
    Route::get('teams/{team}/members', [TeamController::class, 'members'])->name('teams.members.index');
    Route::post('teams/{team}/members', [TeamController::class, 'addMember'])->name('teams.members.store');
    Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember'])
        ->whereNumber('user')
        ->name('teams.members.destroy');

    Route::get('leaves', [LeaveController::class, 'index'])->name('leaves.index');
    Route::post('leaves', [LeaveController::class, 'store'])->name('leaves.store');
    Route::post('leaves/{leaveRequest}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leaveRequest}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
    Route::get('leaves/{leaveRequest}/history', [LeaveController::class, 'history'])->name('leaves.history');
});
