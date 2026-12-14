<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Purchase\Http\Controllers\ApprovalRuleController;
use Afree\Purchase\Http\Controllers\PurchaseOrderController;
use Afree\Purchase\Http\Controllers\PurchaseReceiptController;
use Afree\Purchase\Security\EnsurePurchaseActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsurePurchaseActive::class])
    ->name('purchase.api.')
    ->group(function (): void {
        Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('approvals', [PurchaseOrderController::class, 'approvals'])->name('approvals.index');
        Route::get('receipts', [PurchaseOrderController::class, 'receipts'])->name('receipts.index');
        Route::post('orders', [PurchaseOrderController::class, 'store'])->middleware('throttle:30,1')->name('orders.store');
        Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->whereUuid('order')->name('orders.show');
        Route::post('orders/{order}/submit', [PurchaseOrderController::class, 'submit'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.submit');
        Route::post('orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.approve');
        Route::post('orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.cancel');
        Route::post('orders/{order}/receipts', [PurchaseReceiptController::class, 'store'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.receipts.store');

        Route::get('approval-rules', [ApprovalRuleController::class, 'index'])->name('approval_rules.index');
        Route::post('approval-rules', [ApprovalRuleController::class, 'store'])->middleware('throttle:30,1')->name('approval_rules.store');
        Route::patch('approval-rules/{rule}', [ApprovalRuleController::class, 'update'])->whereUuid('rule')->middleware('throttle:30,1')->name('approval_rules.update');
    });
