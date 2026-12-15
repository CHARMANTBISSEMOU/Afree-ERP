<?php

declare(strict_types=1);

use Afree\Purchase\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])
    ->prefix('purchases')
    ->name('purchase.')
    ->group(function (): void {
        Route::get('/orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::post('/orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
        Route::post('/orders/{order}/receipts', [PurchaseOrderController::class, 'storeReceipt'])->name('orders.receipts.store');
    });