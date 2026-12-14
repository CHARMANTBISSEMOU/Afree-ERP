<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Reporting\Http\Controllers\ReportController;
use Afree\Reporting\Security\EnsureReportingActive;
use Illuminate\Support\Facades\Route;

/*
 * Écrans web des rapports (Lot D).
 * Chargé dans ReportingServiceProvider::boot() avant la route générique /espace/{module}/{tab?}.
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class,
    EnsureReportingActive::class,
])->group(function (): void {
    Route::prefix('espace/afree_reports/rapports')->name('reporting.reports.')->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/{code}', [ReportController::class, 'show'])->where('code', '[a-z_]+')->name('show');
    });

    Route::prefix('espace/afree_reporting/rapports')->name('reporting.alt.reports.')->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/{code}', [ReportController::class, 'show'])->where('code', '[a-z_]+')->name('show');
    });
});
