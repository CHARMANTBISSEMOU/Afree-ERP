<?php

use Illuminate\Support\Facades\Route;

// Préfixe /api/v1/sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===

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
