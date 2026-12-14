<?php

declare(strict_types=1);

namespace Afree\Organisation;

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Organisation\Http\Controllers\OrganizationProfileApiController;
use Afree\Organisation\Http\Middleware\EnsureOrganizationProfileIsReady;
use Afree\Organisation\Infrastructure\DatabaseOrganizationProfileQuery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class FournisseurServices extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrganizationProfileQuery::class, DatabaseOrganizationProfileQuery::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'org');
        $this->loadMigrationsFrom(__DIR__.'/../migrations');

        Route::middleware(['web', 'auth', RequireActiveOrganization::class, EnsureOrganizationProfileIsReady::class])
            ->prefix('organisation')->name('organisation.profil.')->group(function (): void {
                Route::get('/profil', [ProfilOrganisationController::class, 'show'])->name('voir');
                Route::put('/profil', [ProfilOrganisationController::class, 'update'])->name('modifier');
                Route::post('/profil/adresse-depuis-la-carte', [ProfilOrganisationController::class, 'reverseGeocode'])
                    ->middleware('throttle:15,1')->name('adresse');
                Route::get('/logo', [ProfilOrganisationController::class, 'logo'])->name('logo');
            });

        Route::middleware(['web', 'auth', RequireActiveOrganization::class, EnsureOrganizationProfileIsReady::class])
            ->prefix('api/v1/org')->name('org.api.')->group(function (): void {
                Route::get('/profile', [OrganizationProfileApiController::class, 'show'])->name('profile.show');
                Route::put('/profile', [OrganizationProfileApiController::class, 'update'])
                    ->middleware('throttle:30,1')->name('profile.update');
            });
    }
}
