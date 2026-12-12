<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Partner\PartnerController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

/*
 * Fiche partenaire (ADR 0003). Chargé par PartnersServiceProvider::boot() dans le groupe « web ».
 * Les listes « clients » et « fournisseurs » (tâche C2 de M2-C) restent servies par l'aperçu du socle
 * tant qu'elles ne sont pas déclarées ici.
 */
Route::middleware([
    'auth',
    RequireActiveOrganization::class, // membre actif de l'entreprise (sinon 403)
    EnsurePartnersActive::class,      // module actif (sinon 404), puis droit d'accès au module (sinon 403)
])->prefix('espace/afree_partners')->name('partners.')->group(function (): void {
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('clients', [PartnerController::class, 'store'])->defaults('role', 'customer')->name('customers.store');
        Route::post('fournisseurs', [PartnerController::class, 'store'])->defaults('role', 'supplier')->name('suppliers.store');
    });

    Route::prefix('fiche/{partner}')->whereUuid('partner')->group(function (): void {
        Route::get('/', [PartnerController::class, 'show'])->name('show');
    });
});
