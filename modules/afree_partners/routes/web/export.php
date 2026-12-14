<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Export\PartnerExportController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

// Pages web d'export CSV (M2-D) : mêmes contrôles que l'annuaire (connecté, organisation active, module actif).
// Le lien « Exporter » de l'annuaire (M2-C) pointe vers ces deux routes en reprenant les filtres de l'URL.
Route::middleware(['auth', RequireActiveOrganization::class, EnsurePartnersActive::class, 'throttle:10,1'])
    ->prefix('espace/afree_partners')->name('partners.')
    ->group(function (): void {
        Route::get('clients/export', PartnerExportController::class)->defaults('role', 'customer')->name('customers.export');
        Route::get('fournisseurs/export', PartnerExportController::class)->defaults('role', 'supplier')->name('suppliers.export');
    });
