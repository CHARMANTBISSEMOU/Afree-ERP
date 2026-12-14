<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Api\ApiProblemResponses;
use Afree\Hr\Http\Controllers\DepartmentController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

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
});