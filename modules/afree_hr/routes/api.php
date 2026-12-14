<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Http\Controllers\AttendanceController;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_hr.read',
    RequireHrActive::class,
])->prefix('api/v1/hr')->name('api.hr.')->group(function (): void {
    // Ajouter les routes métier ici, avec les droits et contrôles de périmètre
    // propres à chaque opération. Aucun écran fictif n'est déclaré.
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
    Route::get('attendance/today', [AttendanceController::class, 'today'])->name('attendance.today');
});
