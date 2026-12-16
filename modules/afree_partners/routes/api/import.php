<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Http\Import\PartnerImportController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

// Routes API de l'import CSV (M2-D) : même chaîne de contrôle que routes/api/partners.php
// (repli local jusqu'à K06 : session, organisation active, module actif).
// Limitation de débit sur les deux POST : 20 requêtes par minute et par utilisateur.
Route::middleware([ApiProblemResponses::class, 'web', 'auth', RequireActiveOrganization::class, EnsurePartnersActive::class])
    ->prefix('partners')->name('partners.api.import.')
    ->group(function (): void {
        Route::post('import/clients', [PartnerImportController::class, 'storeCustomers'])->middleware('throttle:20,1')->name('customers.store');
        Route::post('import/clients/{import}/confirm', [PartnerImportController::class, 'confirmCustomers'])->middleware('throttle:20,1')->name('customers.confirm');
        Route::post('import/fournisseurs', [PartnerImportController::class, 'storeSuppliers'])->middleware('throttle:20,1')->name('suppliers.store');
        Route::post('import/fournisseurs/{import}/confirm', [PartnerImportController::class, 'confirmSuppliers'])->middleware('throttle:20,1')->name('suppliers.confirm');
        Route::post('import', [PartnerImportController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::post('import/{import}/confirm', [PartnerImportController::class, 'confirm'])->middleware('throttle:20,1')->name('confirm');
        Route::get('import/{import}/errors', [PartnerImportController::class, 'errors'])->name('errors');
    });
