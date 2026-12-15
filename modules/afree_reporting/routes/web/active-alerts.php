<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Reporting\Http\Alert\ActiveAlertController;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Support\Facades\Route;

Route::get('espace/'.ReportingServiceProvider::CATALOG_ID.'/alertes', ActiveAlertController::class)
    ->middleware(['auth', RequireActiveOrganization::class.':reporting.alert.read'])
    ->name('reporting.alerts.index');

Route::post('espace/'.ReportingServiceProvider::CATALOG_ID.'/alertes/seuil-stock', [ActiveAlertController::class, 'updateLowStockThreshold'])
    ->middleware(['auth', 'throttle:30,1', RequireActiveOrganization::class.':reporting.alert.read', RequireActiveOrganization::class.':reporting.rule.manage'])
    ->name('reporting.alerts.stock-threshold');
