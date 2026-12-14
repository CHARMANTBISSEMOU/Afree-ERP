<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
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
        Route::post('leads/{id}/convert', [LeadConversionController::class, 'api'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('leads.convert');
    });
