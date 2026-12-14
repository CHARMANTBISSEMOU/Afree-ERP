<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Http\Api\PartnerListController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

// Fichier des routes API M02 : deux listes GET, une pour les clients et une pour les fournisseurs.
// Repli local jusqu'à K06 : session, organisation active et permissions du socle.
Route::middleware([ApiProblemResponses::class, 'web', 'auth', RequireActiveOrganization::class, EnsurePartnersActive::class])
    ->prefix('partners')->name('partners.api.')
    ->group(function (): void {
        Route::get('clients', PartnerListController::class)->defaults('role', 'customer')->name('customers.index');
        Route::get('fournisseurs', PartnerListController::class)->defaults('role', 'supplier')->name('suppliers.index');
    });
