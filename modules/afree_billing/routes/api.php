<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\Controllers\Api\InvoiceApiController;
use Afree\Billing\Http\Controllers\Api\InvoicePdfController;
use Afree\Billing\Http\Controllers\Api\PaymentApiController;
use Afree\Billing\Http\Controllers\Api\ReceivablesApiController;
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
    Route::post('invoices/{invoice}/issue', [InvoiceApiController::class, 'issue'])
        ->whereUuid('invoice')
        ->middleware('throttle:30,1')
        ->name('invoices.issue');

    Route::get('invoices/{invoice}/pdf', [InvoicePdfController::class, 'show'])
        ->whereUuid('invoice')
        ->name('invoices.pdf');

    Route::get('payments', [PaymentApiController::class, 'index'])->name('payments.index');
    Route::post('payments', [PaymentApiController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('payments.store');
    Route::get('payments/{payment}', [PaymentApiController::class, 'show'])
        ->whereUuid('payment')
        ->name('payments.show');
    Route::post('payments/{payment}/allocations', [PaymentApiController::class, 'allocate'])
        ->whereUuid('payment')
        ->middleware('throttle:30,1')
        ->name('payments.allocate');

    Route::get('receivables', [ReceivablesApiController::class, 'index'])->name('receivables.index');
    Route::post('receivables/detect-overdue', [ReceivablesApiController::class, 'detectOverdue'])
        ->middleware('throttle:10,1')
        ->name('receivables.detect');
});
