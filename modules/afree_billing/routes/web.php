<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Billing\Security\RequireBillingActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_billing.read',
    RequireBillingActive::class,
])->prefix('espace/afree_billing')->name('billing.')->group(function (): void {
    // Chaque tâche ajoute ici ses routes, avec la permission de l'opération.
});