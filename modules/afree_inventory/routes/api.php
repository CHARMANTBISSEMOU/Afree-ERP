<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Inventory\Http\Controllers\AdjustmentController;
use Afree\Inventory\Http\Controllers\DashboardController;
use Afree\Inventory\Http\Controllers\MovementController;
use Afree\Inventory\Http\Controllers\StockLevelController;
use Afree\Inventory\Http\Controllers\ReservationController;
use Afree\Inventory\Http\Controllers\WarehouseController;
use Afree\Inventory\Security\EnsureInventoryActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsureInventoryActive::class])
    ->name('inventory.api.')
    ->group(function (): void {
        Route::get('dashboard', [DashboardController::class, 'api'])->name('dashboard');
        Route::get('stock', [StockLevelController::class, 'index'])->name('stock.index');
        Route::put('stock/threshold', [StockLevelController::class, 'updateThreshold'])
            ->middleware('throttle:30,1')
            ->name('stock.threshold');

        Route::get('warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::post('warehouses', [WarehouseController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('warehouses.store');
        Route::get('warehouses/{warehouse}', [WarehouseController::class, 'show'])
            ->whereUuid('warehouse')
            ->name('warehouses.show');
        Route::patch('warehouses/{warehouse}', [WarehouseController::class, 'update'])
            ->whereUuid('warehouse')
            ->middleware('throttle:30,1')
            ->name('warehouses.update');
        Route::post('warehouses/{warehouse}/default', [WarehouseController::class, 'setDefault'])
            ->whereUuid('warehouse')
            ->middleware('throttle:30,1')
            ->name('warehouses.default');

        Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('reservations', [ReservationController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('reservations.store');
        Route::post('reservations/{reservation}/release', [ReservationController::class, 'release'])
            ->whereUuid('reservation')
            ->middleware('throttle:30,1')
            ->name('reservations.release');
        Route::post('reservations/{reservation}/commit', [ReservationController::class, 'commit'])
            ->whereUuid('reservation')
            ->middleware('throttle:30,1')
            ->name('reservations.commit');
        Route::get('movements', [MovementController::class, 'index'])->name('movements.index');
        Route::post('movements', [MovementController::class, 'store'])
            ->middleware('throttle:30,1')->name('movements.store');

        Route::get('adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::post('adjustments', [AdjustmentController::class, 'store'])->middleware('throttle:30,1')->name('adjustments.store');
        Route::get('adjustments/{adjustment}', [AdjustmentController::class, 'show'])->whereUuid('adjustment')->name('adjustments.show');
        Route::post('adjustments/{adjustment}/lines', [AdjustmentController::class, 'storeLine'])->whereUuid('adjustment')->middleware('throttle:60,1')->name('adjustments.lines.store');
        Route::post('adjustments/{adjustment}/validate', [AdjustmentController::class, 'validateAdjustment'])->whereUuid('adjustment')->middleware('throttle:30,1')->name('adjustments.validate');
        Route::post('adjustments/{adjustment}/cancel', [AdjustmentController::class, 'cancel'])->whereUuid('adjustment')->middleware('throttle:30,1')->name('adjustments.cancel');
    });
