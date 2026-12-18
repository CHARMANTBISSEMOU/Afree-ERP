<?php

use Illuminate\Support\Facades\Route;

// Prefixe /espace/afree_sales deja applique (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chaque membre edite uniquement son propre bloc.

// === Membre 1 : devis ===
Route::middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.quote.read')->group(function (): void {
    $controller = \Afree\Sales\Http\Controllers\QuoteController::class;
    $guard = \Afree\Base\Security\RequireActiveOrganization::class;
    Route::get('/devis', [$controller, 'index'])->name('quotes.index');
    Route::get('/devis/nouveau', [$controller, 'create'])->middleware($guard.':sales.quote.create')->name('quotes.create');
    Route::get('/devis/clients', [$controller, 'searchCustomers'])->name('quotes.customers.search');
    Route::get('/devis/articles', [$controller, 'searchProducts'])->name('quotes.products.search');
    Route::post('/devis', [$controller, 'store'])->middleware($guard.':sales.quote.create')->name('quotes.store');
    Route::get('/devis/{quoteId}', [$controller, 'show'])->whereUuid('quoteId')->name('quotes.show');
    Route::get('/devis/{quoteId}/pdf', \Afree\Sales\Http\Controllers\DownloadQuotePdf::class)
        ->whereUuid('quoteId')->name('quotes.pdf');
    Route::get('/devis/{quoteId}/modifier', [$controller, 'edit'])->whereUuid('quoteId')->middleware($guard.':sales.quote.update')->name('quotes.edit');
    Route::patch('/devis/{quoteId}', [$controller, 'update'])->whereUuid('quoteId')->middleware($guard.':sales.quote.update')->name('quotes.update');
    foreach (['send' => 'envoyer', 'accept' => 'accepter', 'reject' => 'refuser'] as $action => $path) {
        Route::post('/devis/{quoteId}/'.$path, [$controller, $action])
            ->whereUuid('quoteId')->middleware($guard.':sales.quote.'.$action)->name('quotes.'.$action);
    }
});

// === fin Membre 1 ===

// === Membre 2 : commandes ===

Route::middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.read')->group(function (): void {
    Route::get('/commandes', [\Afree\Sales\Http\Controllers\OrderController::class, 'index'])->name('orders.index');
    Route::get('/commandes/{orderId}', [\Afree\Sales\Http\Controllers\OrderController::class, 'show'])->whereUuid('orderId')->name('orders.show');
    Route::post('/devis/{quoteId}/commande', [\Afree\Sales\Http\Controllers\OrderController::class, 'fromQuote'])
        ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.create')
        ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.quote.read')
        ->whereUuid('quoteId')->name('orders.from-quote');
    Route::post('/commandes/{orderId}/valider', [\Afree\Sales\Http\Controllers\OrderController::class, 'validateOrder'])
        ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.validate')
        ->whereUuid('orderId')->name('orders.validate');
    Route::post('/commandes/{orderId}/annuler', [\Afree\Sales\Http\Controllers\OrderController::class, 'cancelOrder'])
        ->middleware(\Afree\Base\Security\RequireActiveOrganization::class.':sales.order.cancel')
        ->whereUuid('orderId')->name('orders.cancel');
});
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

    Route::get('/livraisons/{deliveryId}/pdf', [DeliveryController::class, 'pdf'])
        ->whereUuid('deliveryId')
        ->name('deliveries.pdf');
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
