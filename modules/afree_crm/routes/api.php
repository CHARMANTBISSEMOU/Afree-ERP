<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Crm\Http\Controllers\Api\CrmReadApiController;
use Afree\Crm\Http\Controllers\FollowupController;
use Afree\Crm\Http\Controllers\LeadConversionController;
use Afree\Crm\Security\EnsureCrmActive;
use Illuminate\Support\Facades\Route;

/*
 * API du CRM, documentée dans docs/openapi.yaml. Chargée dans le groupe « web » (session),
 * comme l'API du catalogue : l'organisation active est vérifiée côté serveur.
 */
Route::middleware(['auth', RequireActiveOrganization::class, EnsureCrmActive::class])
    ->prefix('api/v1/crm')
    ->name('crm.api.')
    ->group(function (): void {
        Route::get('leads', [CrmReadApiController::class, 'leads'])->name('leads.index');
        Route::get('leads/{id}', [CrmReadApiController::class, 'lead'])->whereUuid('id')->name('leads.show');
        Route::get('opportunities', [CrmReadApiController::class, 'opportunities'])->name('opportunities.index');
        Route::get('opportunities/{id}', [CrmReadApiController::class, 'opportunity'])->whereUuid('id')->name('opportunities.show');
        Route::post('leads/{id}/convert', [LeadConversionController::class, 'api'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('leads.convert');
        Route::get('followups', [FollowupController::class, 'apiIndex'])->name('followups.index');
        Route::post('leads/{id}/followups', [FollowupController::class, 'apiStore'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('followups.store');
        Route::post('followups/{id}/cancel', [FollowupController::class, 'apiCancel'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('followups.cancel');
    });
