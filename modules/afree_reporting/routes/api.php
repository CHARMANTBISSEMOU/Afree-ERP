<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Reporting\Http\Controllers\ReportController;
use Afree\Reporting\Security\EnsureReportingActive;
use Illuminate\Support\Facades\Route;

/*
 * Endpoints API des rapports et exports sous /api/v1/reporting (cahier des charges §6).
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class,
    EnsureReportingActive::class,
])->group(function (): void {
    Route::post('/reports/{code}/run', [ReportController::class, 'run'])
        ->middleware('throttle:30,1')
        ->where('code', '[a-z_]+')
        ->name('reporting.api.reports.run');

    Route::get('/reports/{code}/export', [ReportController::class, 'export'])
        ->middleware('throttle:30,1')
        ->where('code', '[a-z_]+')
        ->name('reporting.api.reports.export');
});
