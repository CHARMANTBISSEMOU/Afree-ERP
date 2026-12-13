<?php
declare(strict_types=1);

namespace Afree\Organisation;

use Afree\Base\Security\RequireActiveOrganization;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class FournisseurServices extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'org');
        $this->loadMigrationsFrom(__DIR__.'/../migrations');

        Route::middleware(['web', 'auth', RequireActiveOrganization::class])
            ->prefix('organisation')->name('organisation.profil.')->group(function (): void {
                Route::get('/profil', [ProfilOrganisationController::class, 'show'])->name('voir');
                Route::put('/profil', [ProfilOrganisationController::class, 'update'])->name('modifier');
                Route::post('/profil/adresse-depuis-la-carte', [ProfilOrganisationController::class, 'reverseGeocode'])
                    ->middleware('throttle:15,1')->name('adresse');
                Route::get('/logo', [ProfilOrganisationController::class, 'logo'])->name('logo');
            });
    }
}
