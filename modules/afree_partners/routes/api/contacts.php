<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Http\Contact\ContactApiController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes API REST pour les contacts d'un partenaire (tâche B2, issue #88).
 */
Route::middleware([
    ApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
    'throttle:60,1',
])->prefix('partners/{partner}/contacts')
    ->whereUuid('partner')
    ->name('partners.api.contacts.')
    ->group(function (): void {
        Route::get('/', [ContactApiController::class, 'index'])->name('index');
        Route::post('/', [ContactApiController::class, 'store'])->name('store');
        Route::patch('{contact}', [ContactApiController::class, 'update'])->whereUuid('contact')->name('update');
        Route::delete('{contact}', [ContactApiController::class, 'destroy'])->whereUuid('contact')->name('destroy');
    });
