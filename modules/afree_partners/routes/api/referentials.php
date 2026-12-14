<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Http\Referential\ReferentialApiController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Routes API REST pour les catégories et conditions de paiement (tâche B4, issue #90).
 */
Route::middleware([
    ApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class,
    EnsurePartnersActive::class,
    'throttle:60,1',
])->prefix('partners')
    ->name('partners.api.')
    ->group(function (): void {
        Route::get('categories', [ReferentialApiController::class, 'indexCategories'])->name('categories.index');
        Route::post('categories', [ReferentialApiController::class, 'storeCategory'])->name('categories.store');
        Route::patch('categories/{category}', [ReferentialApiController::class, 'updateCategory'])->whereUuid('category')->name('categories.update');

        Route::get('payment-terms', [ReferentialApiController::class, 'indexPaymentTerms'])->name('payment_terms.index');
        Route::post('payment-terms', [ReferentialApiController::class, 'storePaymentTerm'])->name('payment_terms.store');
        Route::patch('payment-terms/{paymentTerm}', [ReferentialApiController::class, 'updatePaymentTerm'])->whereUuid('paymentTerm')->name('payment_terms.update');
    });
