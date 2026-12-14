<?php

use Illuminate\Support\Facades\Route;

// Prefixe /espace/afree_sales deja applique (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chaque membre edite uniquement son propre bloc.

// === Membre 1 : devis ===

// === fin Membre 1 ===

// === Membre 2 : commandes ===

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Http\Controllers\DeliveryController;

Route::middleware(RequireActiveOrganization::class.':sales.order.read')->group(function (): void {
    Route::get('/livraisons', [DeliveryController::class, 'index'])
        ->name('deliveries.index');

    Route::get('/livraisons/{deliveryId}', [DeliveryController::class, 'show'])
        ->whereUuid('deliveryId')
        ->name('deliveries.show');
});

Route::middleware(RequireActiveOrganization::class.':sales.delivery.create')->group(function (): void {
    Route::get('/commandes/{orderId}/livraisons/create', [DeliveryController::class, 'create'])
        ->whereUuid('orderId')
        ->name('deliveries.create');

    Route::post('/commandes/{orderId}/livraisons', [DeliveryController::class, 'store'])
        ->whereUuid('orderId')
        ->name('deliveries.store');
});
// === fin Membre 4 ===
