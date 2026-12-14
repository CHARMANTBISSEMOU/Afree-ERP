<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Contact\ContactController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes web de gestion des contacts d'un partenaire (tâche B2, issue #88).
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
])->prefix('espace/afree_partners/fiche/{partner}/contacts')
    ->whereUuid('partner')
    ->name('partners.contacts.')
    ->group(function (): void {
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('/', [ContactController::class, 'store'])->name('store');
            Route::put('{contact}', [ContactController::class, 'update'])->whereUuid('contact')->name('update');
            Route::delete('{contact}', [ContactController::class, 'destroy'])->whereUuid('contact')->name('destroy');
        });
    });
