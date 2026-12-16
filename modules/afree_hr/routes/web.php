<?php

declare(strict_types=1);
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Controllers\EmployeePageController;
use Afree\Hr\Http\Controllers\EmployeeCsvController;
use Afree\Hr\Http\Controllers\LeavePageController;
use Afree\Hr\Http\Controllers\MyAttendancePage;
use Afree\Hr\Http\Controllers\LeaveController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;
Route::middleware(['web','auth',RequireActiveOrganization::class.':afree.modules.afree_hr.read',RequireHrActive::class])->prefix('espace/afree_hr')->name('hr.')->group(function():void{
 Route::get('/employees',[EmployeePageController::class,'index'])->name('employees.index');
 Route::get('/employees/importer-csv',[EmployeeCsvController::class,'page'])->name('employees.csv.index');
 Route::get('/employees/modele-csv',[EmployeeCsvController::class,'template'])->name('employees.csv.template');
 Route::post('/employees/importer-csv',[EmployeeCsvController::class,'preview'])->middleware('throttle:20,1')->name('employees.csv.preview');
 Route::post('/employees/importer-csv/confirmer',[EmployeeCsvController::class,'confirm'])->middleware('throttle:20,1')->name('employees.csv.confirm');
 Route::get('/employees/exporter-csv',[EmployeeCsvController::class,'export'])->middleware('throttle:20,1')->name('employees.csv.export');

 Route::get('/mon-dossier',[EmployeePageController::class,'mine'])->name('employees.mine');
 Route::get('/mon-pointage',[MyAttendancePage::class,'show'])->name('attendance.mine');
 Route::post('/mon-pointage/arrivee',[MyAttendancePage::class,'arrive'])->name('attendance.mine.arrive');
 Route::post('/mon-pointage/depart',[MyAttendancePage::class,'depart'])->name('attendance.mine.depart');
 Route::get('/employees/{employee}',[EmployeePageController::class,'show'])->whereUuid('employee')->name('employees.show');
 Route::get('/leaves',[LeavePageController::class,'index'])->name('leaves.index');
 Route::post('/leaves',[LeaveController::class,'store'])->name('leaves.store');
 Route::post('/leaves/{leaveRequest}/approve',[LeaveController::class,'approve'])->whereUuid('leaveRequest')->name('leaves.approve');
 Route::get('/leaves/{leaveRequest}/history',[LeaveController::class,'history'])->whereUuid('leaveRequest')->name('leaves.history');
 Route::post('/leaves/{leaveRequest}/reject',[LeaveController::class,'reject'])->whereUuid('leaveRequest')->name('leaves.reject');
});
