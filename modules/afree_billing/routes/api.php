<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\Controllers\Api\InvoiceApiController;
use Afree\Billing\Http\InvoiceController;
use Afree\Billing\Http\ManualInvoiceController;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_billing.read',
    RequireBillingActive::class,
])->prefix('billing')->name('billing.api.')->group(function (): void {
    Route::middleware(RequireActiveOrganization::class.':billing.invoice.read')->group(function (): void {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
            ->whereUuid('invoice')
            ->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])
            ->whereUuid('invoice')
            ->name('invoices.pdf');
    });

    Route::post('invoices', [ManualInvoiceController::class, 'store'])
        ->middleware([RequireActiveOrganization::class.':billing.invoice.create', 'throttle:30,1'])
        ->name('invoices.store');
    Route::post('invoices/{invoice}/issue', [InvoiceApiController::class, 'issue'])
        ->whereUuid('invoice')
        ->middleware([RequireActiveOrganization::class.':billing.invoice.issue', 'throttle:30,1'])
        ->name('invoices.issue');
    Route::post('invoices/{invoice}/cancel', [InvoiceApiController::class, 'cancel'])
        ->whereUuid('invoice')
        ->middleware([RequireActiveOrganization::class.':billing.invoice.cancel', 'throttle:30,1'])
        ->name('invoices.cancel');
});
