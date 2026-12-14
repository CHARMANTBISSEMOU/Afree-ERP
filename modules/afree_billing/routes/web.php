<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\InvoiceController;
use Afree\Billing\Http\ManualInvoiceController;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_billing.read',
    RequireBillingActive::class,
])->prefix('espace/afree_billing')->name('billing.')->group(function (): void {
    Route::middleware(RequireActiveOrganization::class.':billing.invoice.read')->group(function (): void {
        Route::get('factures', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('factures/{invoice}', [InvoiceController::class, 'show'])
            ->whereUuid('invoice')
            ->name('invoices.show');
        Route::get('factures/{invoice}/pdf', [InvoiceController::class, 'pdf'])
            ->whereUuid('invoice')
            ->name('invoices.pdf');
    });

    Route::middleware(RequireActiveOrganization::class.':billing.invoice.create')->group(function (): void {
        Route::get('creer-facture', [ManualInvoiceController::class, 'create'])->name('invoices.create');
        Route::post('factures', [ManualInvoiceController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('invoices.store');
    });

    Route::post('factures/{invoice}/emettre', [InvoiceController::class, 'issue'])
        ->whereUuid('invoice')
        ->middleware(RequireActiveOrganization::class.':billing.invoice.issue')
        ->name('invoices.issue');
    Route::post('factures/{invoice}/annuler', [InvoiceController::class, 'cancel'])
        ->whereUuid('invoice')
        ->middleware(RequireActiveOrganization::class.':billing.invoice.cancel')
        ->name('invoices.cancel');
});
