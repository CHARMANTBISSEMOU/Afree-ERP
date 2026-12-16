<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Inventory\Http\Controllers\MovementController;
use Afree\Inventory\Http\Controllers\AdjustmentController;
use Afree\Inventory\Http\Controllers\AlertController;
use Afree\Inventory\Http\Controllers\DashboardController;
use Afree\Inventory\Http\Controllers\StockLevelController;
use Afree\Inventory\Http\Controllers\ReservationController;
use Afree\Inventory\Http\Controllers\WarehouseController;
use Afree\Inventory\Security\EnsureInventoryActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsureInventoryActive::class])
    ->prefix('espace/afree_inventory')
    ->name('inventory.')
    ->group(function (): void {
        Route::get('/', static fn () => redirect()->route('inventory.stock.index'))->name('index');

        Route::get('tableau-de-bord', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('niveaux', [StockLevelController::class, 'index'])->name('stock.index');
        Route::get('niveaux/exporter', [StockLevelController::class, 'export'])->middleware('throttle:30,1')->name('stock.export');
        Route::post('niveaux/seuil', [StockLevelController::class, 'updateThreshold'])
            ->middleware('throttle:30,1')
            ->name('stock.threshold');
        Route::get('alertes', [AlertController::class, 'index'])->name('alerts.index');
        Route::post('alertes/tout-vu', [AlertController::class, 'acknowledgeAll'])
            ->middleware('throttle:30,1')
            ->name('alerts.acknowledge_all');
        Route::post('alertes/{alert}/vue', [AlertController::class, 'acknowledge'])
            ->whereUuid('alert')
            ->middleware('throttle:60,1')
            ->name('alerts.acknowledge');

        Route::get('entrees/nouvelle', [MovementController::class, 'createReceipt'])->name('movements.receipt.create');
        Route::post('entrees', [MovementController::class, 'storeReceipt'])
            ->middleware('throttle:30,1')
            ->name('movements.receipt.store');
        Route::get('sorties/nouvelle', [MovementController::class, 'createIssue'])->name('movements.issue.create');
        Route::post('sorties', [MovementController::class, 'storeIssue'])
            ->middleware('throttle:30,1')
            ->name('movements.issue.store');
        Route::get('transferts/nouveau', [MovementController::class, 'createTransfer'])->name('movements.transfer.create');
        Route::post('transferts', [MovementController::class, 'storeTransfer'])
            ->middleware('throttle:30,1')
            ->name('movements.transfer.store');
        Route::get('mouvements', [MovementController::class, 'history'])->name('movements.index');

        Route::get('reservations', [ReservationController::class, 'webIndex'])->name('reservations.index');
        Route::post('reservations', [ReservationController::class, 'webStore'])
            ->middleware('throttle:30,1')
            ->name('reservations.store');
        Route::post('reservations/{reservation}/liberer', [ReservationController::class, 'webRelease'])
            ->whereUuid('reservation')
            ->middleware('throttle:30,1')
            ->name('reservations.release');
        Route::post('reservations/{reservation}/expedier', [ReservationController::class, 'webCommit'])
            ->whereUuid('reservation')
            ->middleware('throttle:30,1')
            ->name('reservations.commit');

        Route::get('entrepots', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::get('entrepots/nouveau', [WarehouseController::class, 'create'])->name('warehouses.create');
        Route::post('entrepots', [WarehouseController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('warehouses.store');
        Route::get('entrepots/{warehouse}', [WarehouseController::class, 'show'])
            ->whereUuid('warehouse')
            ->name('warehouses.show');
        Route::get('entrepots/{warehouse}/modifier', [WarehouseController::class, 'edit'])
            ->whereUuid('warehouse')
            ->name('warehouses.edit');
        Route::patch('entrepots/{warehouse}', [WarehouseController::class, 'update'])
            ->whereUuid('warehouse')
            ->middleware('throttle:30,1')
            ->name('warehouses.update');
        Route::post('entrepots/{warehouse}/defaut', [WarehouseController::class, 'setDefault'])
            ->whereUuid('warehouse')
            ->middleware('throttle:30,1')
            ->name('warehouses.default');

        Route::get('inventaires', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('inventaires/nouveau', [AdjustmentController::class, 'create'])->name('adjustments.create');
        Route::post('inventaires', [AdjustmentController::class, 'store'])->middleware('throttle:30,1')->name('adjustments.store');
        Route::get('inventaires/modele-csv', [AdjustmentController::class, 'countTemplate'])->name('adjustments.csv.template');
        Route::post('inventaires/{adjustment}/importer', [AdjustmentController::class, 'importCounts'])->whereUuid('adjustment')->middleware('throttle:10,1')->name('adjustments.csv.import');
        Route::get('inventaires/{adjustment}', [AdjustmentController::class, 'show'])->whereUuid('adjustment')->name('adjustments.show');
        Route::post('inventaires/{adjustment}/lignes', [AdjustmentController::class, 'storeLine'])->whereUuid('adjustment')->middleware('throttle:60,1')->name('adjustments.lines.store');
        Route::post('inventaires/{adjustment}/valider', [AdjustmentController::class, 'validateAdjustment'])->whereUuid('adjustment')->middleware('throttle:30,1')->name('adjustments.validate');
        Route::post('inventaires/{adjustment}/annuler', [AdjustmentController::class, 'cancel'])->whereUuid('adjustment')->middleware('throttle:30,1')->name('adjustments.cancel');
    });
