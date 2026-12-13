<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_hr.read',
    RequireHrActive::class,
])->prefix('espace/afree_hr')->name('hr.')->group(function (): void {
    // Ajouter les routes métier ici, avec les droits et contrôles de périmètre
    // propres à chaque opération. Aucun écran fictif n'est déclaré.
});
<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    'auth',
    RequireActiveOrganization::class.':afree.modules.afree_hr.read',
    RequireHrActive::class,
])->prefix('espace/afree_hr')->name('hr.')->group(function (): void {
    // Ajouter les routes métier ici, avec les droits et contrôles de périmètre
    // propres à chaque opération. Aucun écran fictif n'est déclaré.
});
