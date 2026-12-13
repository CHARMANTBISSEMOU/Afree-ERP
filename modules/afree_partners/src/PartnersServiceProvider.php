<?php

declare(strict_types=1);

namespace Afree\Partners;

use Afree\Partners\Application\Commands\CreateCustomer;
use Afree\Partners\Console\SyncPartnerPermissions;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe hérite (extends) de ServiceProvider de Laravel et redéfinit ses méthodes register() et boot().
 * - register() sert à déclarer des services dans le conteneur ; boot() s'exécute une fois tous les providers enregistrés.
 * - final : interdit à une autre classe d'en hériter ; on ferme ce qui n'est pas prévu pour être étendu.
 * - Constante de classe (public const MODULE_ID) : valeur fixe partagée, lue avec PartnersServiceProvider::MODULE_ID.
 * - declare(strict_types=1) : PHP refuse les conversions de type implicites (passer "12" à un paramètre int lève une erreur).
 */
final class PartnersServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_partners';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/partners.php', 'partners');

        // Contrats publics : les autres modules demandent l'interface, le conteneur fournit la classe.
        $this->app->bind(CustomerCommand::class, CreateCustomer::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'partners');
        $this->loadTranslationsFrom($root.'/resources/lang', 'partners');

        // Chargées dans boot() : ces routes sont enregistrées avant celles de routes/web.php
        // et passent donc avant la route générique d'aperçu /espace/{module}/{tab?} (ADR 0003).
        if (! $this->app->routesAreCached()) {
            foreach (glob($root.'/routes/web/*.php') ?: [] as $file) {
                Route::middleware('web')->group($file);
            }
            foreach (glob($root.'/routes/api/*.php') ?: [] as $file) {
                Route::middleware('api')->prefix('api/v1')->group($file);
            }
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPartnerPermissions::class]);
        }
    }
}
