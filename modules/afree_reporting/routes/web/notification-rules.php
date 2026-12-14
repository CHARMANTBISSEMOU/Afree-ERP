<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Http\Alert\NotificationRuleController;
use Illuminate\Support\Facades\Route;

/*
 * Réglages des règles d'alerte. Chargé par ReportingServiceProvider::boot() dans le groupe « web ».
 * RequireActiveOrganization:<permission> vérifie l'appartenance à l'entreprise (sinon 403) puis la permission (sinon 403).
 */
Route::middleware(['auth'])->prefix('espace/afree_reporting')->name('reporting.')->group(function (): void {
    Route::get('notification-rules', [NotificationRuleController::class, 'index'])
        ->middleware(RequireActiveOrganization::class.':reporting.alert.read')
        ->name('rules.index');

    Route::middleware(['throttle:30,1', RequireActiveOrganization::class.':reporting.rule.manage'])->group(function (): void {
        Route::put('notification-rules/{code}', [NotificationRuleController::class, 'update'])
            ->whereIn('code', AlertRuleSetting::knownCodes())
            ->name('rules.update');
    });
});
