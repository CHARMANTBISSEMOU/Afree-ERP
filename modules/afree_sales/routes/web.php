<?php

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Http\Controllers\QuoteScreenController;
use Illuminate\Support\Facades\Route;

// Préfixe /espace/afree_sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===
Route::get('quotes', [QuoteScreenController::class, 'index'])->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.index');
Route::get('quotes/create', [QuoteScreenController::class, 'create'])->middleware(RequireActiveOrganization::class.':sales.quote.create')->name('quotes.create');
Route::post('quotes', [QuoteScreenController::class, 'store'])->middleware(RequireActiveOrganization::class.':sales.quote.create')->name('quotes.store');
Route::get('quotes/{id}', [QuoteScreenController::class, 'show'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.show');
Route::get('quotes/{id}/print', [QuoteScreenController::class, 'print'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.read')->name('quotes.print');
Route::get('quotes/{id}/edit', [QuoteScreenController::class, 'edit'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.update')->name('quotes.edit');
Route::put('quotes/{id}', [QuoteScreenController::class, 'update'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.update')->name('quotes.update');
Route::post('quotes/{id}/send', [QuoteScreenController::class, 'send'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.send')->name('quotes.send');
Route::post('quotes/{id}/accept', [QuoteScreenController::class, 'accept'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.accept')->name('quotes.accept');
Route::post('quotes/{id}/reject', [QuoteScreenController::class, 'reject'])->whereUuid('id')->middleware(RequireActiveOrganization::class.':sales.quote.reject')->name('quotes.reject');

// === fin Membre 1 ===

// === Membre 2 : commandes ===

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

// === fin Membre 4 ===
