<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Address\AddressApiController;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes API REST pour les adresses d'un partenaire (tâche B3, issue #89).
 */
Route::middleware([
    ApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
    'throttle:60,1',
])->prefix('partners/{partner}/addresses')
    ->whereUuid('partner')
    ->name('partners.api.addresses.')
    ->group(function (): void {
        Route::get('/', [AddressApiController::class, 'index'])->name('index');
        Route::post('/', [AddressApiController::class, 'store'])->name('store');
        Route::patch('{address}', [AddressApiController::class, 'update'])->whereUuid('address')->name('update');
        Route::delete('{address}', [AddressApiController::class, 'destroy'])->whereUuid('address')->name('destroy');
    });
