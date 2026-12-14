<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Http\Api\ApiProblemResponses;
use Afree\Partners\Http\Export\PartnerExportController;
use Afree\Partners\Security\EnsurePartnersActive;
use Illuminate\Support\Facades\Route;

// Routes API d'export CSV (M2-D) : même chaîne de contrôle que routes/api/partners.php, 10 requêtes par minute.
Route::middleware([ApiProblemResponses::class, 'web', 'auth', RequireActiveOrganization::class, EnsurePartnersActive::class, 'throttle:10,1'])
    ->prefix('partners')->name('partners.api.')
    ->group(function (): void {
        Route::get('clients/export', PartnerExportController::class)->defaults('role', 'customer')->name('customers.export');
        Route::get('fournisseurs/export', PartnerExportController::class)->defaults('role', 'supplier')->name('suppliers.export');
    });
