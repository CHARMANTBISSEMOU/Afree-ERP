<?php

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Http\Controllers\QuoteApiController;
use Illuminate\Support\Facades\Route;

// Préfixe /api/v1/sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===
Route::get('quotes', [QuoteApiController::class, 'index'])->middleware(RequireActiveOrganization::class.':sales.quote.read');
Route::get('quotes/{id}', [QuoteApiController::class, 'show'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.read');
Route::post('quotes', [QuoteApiController::class, 'store'])->middleware(RequireActiveOrganization::class.':sales.quote.create');
Route::put('quotes/{id}', [QuoteApiController::class, 'update'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.update');
Route::post('quotes/{id}/send', [QuoteApiController::class, 'send'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.send');
Route::post('quotes/{id}/accept', [QuoteApiController::class, 'accept'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.accept');
Route::post('quotes/{id}/reject', [QuoteApiController::class, 'reject'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.reject');

// === fin Membre 1 ===

// === Membre 2 : commandes ===

Route::post('/orders/{orderId}/cancel', [\Afree\Sales\Http\Controllers\OrderController::class, 'cancelOrder'])
    ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.read')
    ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.cancel')
    ->whereUuid('orderId')->name('orders.cancel');

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

// === fin Membre 4 ===
