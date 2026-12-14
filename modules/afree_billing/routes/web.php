<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Http\Controllers\Web\PaymentWebController;
use Afree\Billing\Http\Controllers\Web\ReceivablesWebController;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_billing.read',
    RequireBillingActive::class,
])->prefix('espace/afree_billing')->name('billing.')->group(function (): void {
    Route::get('paiements', [PaymentWebController::class, 'index'])->name('payments.index');
    Route::get('paiements/nouveau', [PaymentWebController::class, 'create'])->name('payments.create');
    Route::get('paiements/{payment}', [PaymentWebController::class, 'show'])
        ->whereUuid('payment')
        ->name('payments.show');

    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('paiements', [PaymentWebController::class, 'store'])->name('payments.store');
        Route::post('paiements/{payment}/imputer', [PaymentWebController::class, 'allocate'])
            ->whereUuid('payment')
            ->name('payments.allocate');
    });

    Route::get('impayes', [ReceivablesWebController::class, 'index'])->name('receivables.index');
    Route::post('impayes/verifier', [ReceivablesWebController::class, 'detectOverdue'])
        ->middleware('throttle:10,1')
        ->name('receivables.detect');
});
