<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\Controllers\Web\PaymentWebController;
use Afree\Billing\Http\Controllers\Web\ReceivablesWebController;
use Afree\Billing\Http\Controllers\Web\CreditNoteWebController;
use Afree\Billing\Http\InvoiceController;
use Afree\Billing\Http\LookupInvoiceCatalogArticle;
use Afree\Billing\Http\ListInvoiceCatalogProducts;
use Afree\Billing\Http\ManualInvoiceController;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class,
    RequireBillingActive::class,
])->prefix('espace/afree_billing')->name('billing.')->group(function (): void {
    Route::middleware(RequireActiveOrganization::class.':billing.invoice.read')->group(function (): void {
        Route::get('factures', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('factures/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
        Route::get('factures/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereUuid('invoice')->name('invoices.pdf');
    });
    Route::middleware(RequireActiveOrganization::class.':billing.invoice.create')->group(function (): void {
        Route::get('creer-facture', [ManualInvoiceController::class, 'create'])->name('invoices.create');
        Route::get('creer-facture/article', LookupInvoiceCatalogArticle::class)
            ->middleware([RequireActiveOrganization::class.':afree.modules.afree_catalog.read',
                RequireActiveOrganization::class.':catalog.product.read'])
            ->name('invoices.catalog-article');
        Route::get('creer-facture/catalogue', ListInvoiceCatalogProducts::class)
            ->middleware([RequireActiveOrganization::class.':afree.modules.afree_catalog.read',
                RequireActiveOrganization::class.':catalog.product.read'])
            ->name('invoices.catalog-grid');
        Route::post('factures', [ManualInvoiceController::class, 'store'])->middleware('throttle:30,1')->name('invoices.store');
    });
    Route::post('factures/{invoice}/emettre', [InvoiceController::class, 'issue'])
        ->whereUuid('invoice')->middleware(RequireActiveOrganization::class.':billing.invoice.issue')->name('invoices.issue');
    Route::post('factures/{invoice}/annuler', [InvoiceController::class, 'cancel'])
        ->whereUuid('invoice')->middleware(RequireActiveOrganization::class.':billing.invoice.cancel')->name('invoices.cancel');
    Route::post('factures/{invoice}/avoirs', [CreditNoteWebController::class, 'store'])
        ->whereUuid('invoice')->middleware(RequireActiveOrganization::class.':billing.creditnote.create')->name('invoices.credit-notes.store');

    Route::middleware(RequireActiveOrganization::class.':afree.modules.afree_billing.read')->group(function (): void {
        Route::middleware(RequireActiveOrganization::class.':billing.payment.read')->group(function (): void {
            Route::get('paiements', [PaymentWebController::class, 'index'])->name('payments.index');
            Route::get('paiements/nouveau', [PaymentWebController::class, 'create'])->name('payments.create');
            Route::get('paiements/{payment}', [PaymentWebController::class, 'show'])->whereUuid('payment')->name('payments.show');
            Route::get('impayes', [ReceivablesWebController::class, 'index'])->name('receivables.index');
        });
        Route::middleware(RequireActiveOrganization::class.':billing.payment.create')->group(function (): void {
            Route::post('paiements', [PaymentWebController::class, 'store'])->middleware('throttle:30,1')->name('payments.store');
            Route::post('paiements/{payment}/imputer', [PaymentWebController::class, 'allocate'])
                ->whereUuid('payment')->middleware('throttle:30,1')->name('payments.allocate');
        });
        Route::post('impayes/verifier', [ReceivablesWebController::class, 'detectOverdue'])
            ->middleware([RequireActiveOrganization::class.':billing.payment.read', 'throttle:10,1'])
            ->name('receivables.detect');
    });
});
