<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Purchase\Http\Controllers\ApprovalRuleController;
use Afree\Purchase\Http\Controllers\PurchaseOrderController;
use Afree\Purchase\Http\Controllers\PurchaseOrderCsvController;
use Afree\Purchase\Http\Controllers\PurchaseQuoteRequestController;
use Afree\Purchase\Http\Controllers\PurchaseReceiptController;
use Afree\Purchase\Http\Controllers\ReorderSuggestionController;
use Afree\Purchase\Security\EnsurePurchaseActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsurePurchaseActive::class])
    ->prefix('espace/afree_purchase')
    ->name('purchase.')
    ->group(function (): void {
        Route::get('reapprovisionnement', [ReorderSuggestionController::class, 'index'])->name('reorder.index');
        Route::get('demandes-de-prix', [PurchaseQuoteRequestController::class, 'index'])->name('quotes.index');
        Route::get('demandes-de-prix/creer', [PurchaseQuoteRequestController::class, 'create'])->name('quotes.create');
        Route::post('demandes-de-prix', [PurchaseQuoteRequestController::class, 'store'])->middleware('throttle:30,1')->name('quotes.store');
        Route::get('demandes-de-prix/{quote}', [PurchaseQuoteRequestController::class, 'show'])->whereUuid('quote')->name('quotes.show');
        Route::post('demandes-de-prix/{quote}/propositions/{supplier}', [PurchaseQuoteRequestController::class, 'offer'])->whereUuid(['quote', 'supplier'])->middleware('throttle:30,1')->name('quotes.offer');
        Route::post('demandes-de-prix/{quote}/propositions/{supplier}/convertir', [PurchaseQuoteRequestController::class, 'convert'])->whereUuid(['quote', 'supplier'])->middleware('throttle:30,1')->name('quotes.convert');

        Route::get('/', static fn () => redirect()->route('purchase.orders.index'))->name('index');

        Route::get('commandes', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('commandes/importer', [PurchaseOrderCsvController::class, 'create'])->name('orders.import');
        Route::get('commandes/modele-csv', [PurchaseOrderCsvController::class, 'template'])->name('orders.csv.template');
        Route::post('commandes/importer', [PurchaseOrderCsvController::class, 'preview'])->middleware('throttle:15,1')->name('orders.csv.preview');
        Route::post('commandes/importer/confirmer', [PurchaseOrderCsvController::class, 'confirm'])->middleware('throttle:15,1')->name('orders.csv.confirm');
        Route::get('commandes/exporter', [PurchaseOrderCsvController::class, 'export'])->name('orders.csv.export');
        Route::get('commandes/creer', [PurchaseOrderController::class, 'create'])->name('orders.create');
        Route::get('approbations', [PurchaseOrderController::class, 'approvals'])->name('approvals.index');
        Route::get('receptions', [PurchaseOrderController::class, 'receipts'])->name('receipts.index');
        Route::post('commandes', [PurchaseOrderController::class, 'store'])->middleware('throttle:30,1')->name('orders.store');
        Route::get('commandes/{order}', [PurchaseOrderController::class, 'show'])->whereUuid('order')->name('orders.show');
        Route::post('commandes/{order}/soumettre', [PurchaseOrderController::class, 'submit'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.submit');
        Route::post('commandes/{order}/approuver', [PurchaseOrderController::class, 'approve'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.approve');
        Route::post('commandes/{order}/annuler', [PurchaseOrderController::class, 'cancel'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.cancel');
        Route::post('commandes/{order}/receptions', [PurchaseReceiptController::class, 'store'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.receipts.store');

        Route::get('regles-approbation', [ApprovalRuleController::class, 'index'])->name('approval_rules.index');
        Route::post('regles-approbation', [ApprovalRuleController::class, 'store'])->middleware('throttle:30,1')->name('approval_rules.store');
        Route::patch('regles-approbation/{rule}', [ApprovalRuleController::class, 'update'])->whereUuid('rule')->middleware('throttle:30,1')->name('approval_rules.update');
    });
