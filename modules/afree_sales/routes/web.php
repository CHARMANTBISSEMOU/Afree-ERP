<?php

use Illuminate\Support\Facades\Route;
use Afree\Sales\Http\Controllers\OrderController;
// Préfixe /espace/afree_sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===

// === fin Membre 1 ===

// === Membre 2 : commandes ===
Route::get('/orders', [OrderController::class, 'webIndex'])->name('orders.index');
Route::get('/orders/{id}', [OrderController::class, 'webShow'])->name('orders.show');
Route::post('/orders/{id}/validate', [OrderController::class, 'webValidate'])->name('orders.validate');
Route::post('/orders/{id}/cancel', [OrderController::class, 'webCancel'])->name('orders.cancel');

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

// === fin Membre 4 ===
