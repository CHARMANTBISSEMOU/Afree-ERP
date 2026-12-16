<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Partner\PartnerController;
use Afree\Partners\Http\Partner\PartnerDirectoryController;
use Afree\Partners\Http\Import\PartnerImportController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Fichier d'entrée des pages web M02 : annuaires et fiches partenaires.
 * Le groupe applique authentification, organisation active et activation du module ;
 * ses URLs réelles prennent priorité sur l'aperçu générique du socle (ADR 0003).
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class, // membre actif de l'entreprise (sinon 403)
    EnsurePartnersActive::class,      // module actif (sinon 404), puis droit d'accès au module (sinon 403)
])->prefix('espace/afree_partners')->name('partners.')->group(function (): void {
    Route::get('clients', PartnerDirectoryController::class)->defaults('role', 'customer')->name('customers.index');
    Route::get('fournisseurs', PartnerDirectoryController::class)->defaults('role', 'supplier')->name('suppliers.index');
    Route::get('clients/importer', [PartnerImportController::class, 'page'])->name('customers.import');
    Route::get('clients/importer/modele', [PartnerImportController::class, 'template'])->name('customers.import.template');
    Route::get('fournisseurs/importer', [PartnerImportController::class, 'page'])->defaults('role', 'supplier')->name('suppliers.import');
    Route::get('fournisseurs/importer/modele', [PartnerImportController::class, 'template'])->defaults('role', 'supplier')->name('suppliers.import.template');

    Route::get('nouveau-client', [PartnerController::class, 'create'])->defaults('role', 'customer')->name('customers.create');
    Route::get('nouveau-fournisseur', [PartnerController::class, 'create'])->defaults('role', 'supplier')->name('suppliers.create');

    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('clients', [PartnerController::class, 'store'])->defaults('role', 'customer')->name('customers.store');
        Route::post('fournisseurs', [PartnerController::class, 'store'])->defaults('role', 'supplier')->name('suppliers.store');
    });

    Route::prefix('fiche/{partner}')->whereUuid('partner')->group(function (): void {
        Route::get('/', [PartnerController::class, 'show'])->name('show');
        Route::get('modifier', [PartnerController::class, 'edit'])->name('edit');
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::put('/', [PartnerController::class, 'update'])->name('update');
            Route::post('archiver', [PartnerController::class, 'archive'])->name('archive');
            Route::post('reactiver', [PartnerController::class, 'reactivate'])->name('reactivate');
        });
    });
});
