<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\Controllers\Api\InvoiceApiController;
use Afree\Billing\Http\Controllers\Api\CreditNoteApiController;
use Afree\Billing\Http\Controllers\Api\PaymentApiController;
use Afree\Billing\Http\Controllers\Api\ReceivablesApiController;
use Afree\Billing\Http\InvoiceController;
use Afree\Billing\Http\ManualInvoiceController;
use Afree\Billing\Http\Middleware\BillingApiProblemResponses;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    BillingApiProblemResponses::class,
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_billing.read',
    RequireBillingActive::class,
])->prefix('billing')->name('billing.api.')->group(function (): void {
    Route::middleware(RequireActiveOrganization::class.':billing.invoice.read')->group(function (): void {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereUuid('invoice')->name('invoices.pdf');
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
    Route::post('invoices/{invoice}/credit-notes', [CreditNoteApiController::class, 'store'])
        ->whereUuid('invoice')
        ->middleware([RequireActiveOrganization::class.':billing.creditnote.create', 'throttle:30,1'])
        ->name('invoices.credit-notes.store');

    Route::middleware(RequireActiveOrganization::class.':billing.payment.read')->group(function (): void {
        Route::get('payments', [PaymentApiController::class, 'index'])->name('payments.index');
        Route::get('payments/export', [PaymentApiController::class, 'exportCsv'])->name('payments.export');
        Route::get('payments/{payment}', [PaymentApiController::class, 'show'])->whereUuid('payment')->name('payments.show');
        Route::get('receivables', [ReceivablesApiController::class, 'index'])->name('receivables.index');
        Route::get('receivables/export', [ReceivablesApiController::class, 'exportCsv'])->name('receivables.export');
    });
    Route::post('payments', [PaymentApiController::class, 'store'])
        ->middleware([RequireActiveOrganization::class.':billing.payment.create', 'throttle:30,1'])
        ->name('payments.store');
    Route::post('payments/{payment}/allocations', [PaymentApiController::class, 'allocate'])
        ->whereUuid('payment')
        ->middleware([RequireActiveOrganization::class.':billing.payment.create', 'throttle:30,1'])
        ->name('payments.allocate');
    Route::post('receivables/detect-overdue', [ReceivablesApiController::class, 'detectOverdue'])
        ->middleware([RequireActiveOrganization::class.':billing.payment.read', 'throttle:10,1'])
        ->name('receivables.detect');
});
