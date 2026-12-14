<?php

use Illuminate\Support\Facades\Route;
use Afree\Sales\Http\Controllers\OrderController;
// Préfixe /api/v1/sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===

// === fin Membre 1 ===

// === Membre 2 : commandes ===
Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
Route::post('/quotes/{id}/convert', [OrderController::class, 'convert'])->name('quotes.convert');
Route::post('/orders/{id}/validate', [OrderController::class, 'validate'])->name('orders.validate');
Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

// === fin Membre 4 ===
