<?php

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Http\Controllers\QuoteScreenController;
use Illuminate\Support\Facades\Route;

// Prefixe /espace/afree_sales deja applique (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chaque membre edite uniquement son propre bloc.

// === Membre 1 : devis ===
Route::get('quotes/products', [QuoteScreenController::class, 'searchProducts'])->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.products.search');
Route::get('quotes', [QuoteScreenController::class, 'index'])->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.index');
Route::get('quotes/create', [QuoteScreenController::class, 'create'])->middleware(RequireActiveOrganization::class.':sales.quote.create')->name('quotes.create');
Route::post('quotes', [QuoteScreenController::class, 'store'])->middleware(RequireActiveOrganization::class.':sales.quote.create')->name('quotes.store');
Route::get('quotes/{quoteId}', [QuoteScreenController::class, 'show'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.show');
Route::get('quotes/{quoteId}/print', [QuoteScreenController::class, 'print'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.print');
Route::get('quotes/{quoteId}/edit', [QuoteScreenController::class, 'edit'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.update')->name('quotes.edit');
Route::match(['put', 'patch'], 'quotes/{quoteId}', [QuoteScreenController::class, 'update'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.update')->name('quotes.update');
Route::post('quotes/{quoteId}/send', [QuoteScreenController::class, 'send'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.send')->name('quotes.send');
Route::post('quotes/{quoteId}/accept', [QuoteScreenController::class, 'accept'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.accept')->name('quotes.accept');
Route::post('quotes/{quoteId}/reject', [QuoteScreenController::class, 'reject'])->whereUuid('quoteId')->middleware(RequireActiveOrganization::class.':sales.quote.reject')->name('quotes.reject');

// Compatibilité avec les liens et formulaires publiés avant le passage à /quotes.
Route::prefix('devis')->middleware(RequireActiveOrganization::class.':sales.quote.read')->group(function (): void {
    $controller = QuoteScreenController::class;
    $guard = RequireActiveOrganization::class;

    Route::get('/', [$controller, 'index']);
    Route::get('nouveau', [$controller, 'create'])->middleware($guard.':sales.quote.create');
    Route::get('articles', [$controller, 'searchProducts']);
    Route::post('/', [$controller, 'store'])->middleware($guard.':sales.quote.create');
    Route::get('{quoteId}', [$controller, 'show'])->whereUuid('quoteId');
    Route::get('{quoteId}/modifier', [$controller, 'edit'])->whereUuid('quoteId')->middleware($guard.':sales.quote.update');
    Route::patch('{quoteId}', [$controller, 'update'])->whereUuid('quoteId')->middleware($guard.':sales.quote.update');
    foreach (['send' => 'envoyer', 'accept' => 'accepter', 'reject' => 'refuser'] as $action => $path) {
        Route::post('{quoteId}/'.$path, [$controller, $action])
            ->whereUuid('quoteId')->middleware($guard.':sales.quote.'.$action);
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
