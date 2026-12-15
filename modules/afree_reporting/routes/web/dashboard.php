<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Reporting\Http\Controllers\DashboardController;
use Afree\Reporting\Security\EnsureReportingActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsureReportingActive::class])->group(function (): void {
    Route::get('/espace/afree_reports/tableau-de-bord', [DashboardController::class, 'index'])->name('reporting.dashboard');
    Route::get('/espace/afree_reporting/tableau-de-bord', [DashboardController::class, 'index'])->name('reporting.alt.dashboard');
});
