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
    RequireActiveOrganization::class,
    RequireBillingActive::class,
])->prefix('espace/afree_billing')->name('billing.')->group(function (): void {
    // Lecture des factures : réservée aux comptes disposant de billing.invoice.read.
    Route::middleware([RequireActiveOrganization::class.':billing.invoice.read'])->group(function (): void {
        Route::get('factures', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('factures/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
    });

    // Création manuelle d'un brouillon : réservée aux comptes disposant de billing.invoice.create (distinct de la lecture).
    Route::middleware([RequireActiveOrganization::class.':billing.invoice.create'])->group(function (): void {
        Route::get('creer-facture', [ManualInvoiceController::class, 'create'])->name('invoices.create');
        Route::post('factures', [ManualInvoiceController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('invoices.store');
    });
});
