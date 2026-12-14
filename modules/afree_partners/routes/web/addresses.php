<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Address\AddressController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes web de gestion des adresses d'un partenaire (tâche B3, issue #89).
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
])->prefix('espace/afree_partners/fiche/{partner}/adresses')
    ->whereUuid('partner')
    ->name('partners.addresses.')
    ->group(function (): void {
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('/', [AddressController::class, 'store'])->name('store');
            Route::put('{address}', [AddressController::class, 'update'])->whereUuid('address')->name('update');
            Route::delete('{address}', [AddressController::class, 'destroy'])->whereUuid('address')->name('destroy');
        });
    });
