<?php

declare(strict_types=1);
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Controllers\EmployeePageController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;
Route::middleware(['web','auth',RequireActiveOrganization::class.':afree.modules.afree_hr.read',RequireHrActive::class])->prefix('espace/afree_hr')->name('hr.')->group(function():void{
 Route::get('/employees',[EmployeePageController::class,'index'])->name('employees.index');
 Route::get('/employees/{employee}',[EmployeePageController::class,'show'])->whereUuid('employee')->name('employees.show');
});
