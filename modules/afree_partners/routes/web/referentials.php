<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Referential\ReferentialController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes web de gestion des référentiels partenaires : catégories et conditions de paiement (tâche B4, issue #90).
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
])->prefix('espace/afree_partners/reglages')
    ->name('partners.referentials.')
    ->group(function (): void {
        Route::get('/', [ReferentialController::class, 'index'])->name('index');

        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('categories', [ReferentialController::class, 'storeCategory'])->name('categories.store');
            Route::put('categories/{category}', [ReferentialController::class, 'updateCategory'])->whereUuid('category')->name('categories.update');
            Route::post('conditions-paiement', [ReferentialController::class, 'storePaymentTerm'])->name('payment_terms.store');
            Route::put('conditions-paiement/{paymentTerm}', [ReferentialController::class, 'updatePaymentTerm'])->whereUuid('paymentTerm')->name('payment_terms.update');
        });
    });
