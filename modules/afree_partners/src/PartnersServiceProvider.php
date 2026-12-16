<?php

declare(strict_types=1);

namespace Afree\Partners;

use Afree\Base\Contracts\Events\UserDeactivated;
use Afree\Base\Contracts\Services\UserDirectory;
use Afree\Partners\Application\Commands\CreateCustomer;
use Afree\Partners\Application\Referential\UserDirectoryGateway;
use Afree\Partners\Console\PurgePartnerImports;
use Afree\Partners\Console\SyncPartnerPermissions;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\CustomerRecordAccess;
use Afree\Partners\Security\WebCustomerRecordAccess;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Partners\Contracts\Services\PaymentTermQuery;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Partners\Infrastructure\Queries\EloquentCustomerQuery;
use Afree\Partners\Infrastructure\Queries\EloquentPartnerSearch;
use Afree\Partners\Infrastructure\Queries\EloquentPaymentTermQuery;
use Afree\Partners\Infrastructure\Queries\EloquentSupplierQuery;
use Afree\Partners\Infrastructure\Referential\BaseUserDirectory;
use Afree\Partners\Infrastructure\Referential\NullUserDirectory;
use Afree\Partners\Listeners\UnassignDeactivatedSalesRep;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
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
        $this->app->bind(CustomerQuery::class, EloquentCustomerQuery::class);
        $this->app->bind(CustomerRecordAccess::class, WebCustomerRecordAccess::class);
        $this->app->bind(SupplierQuery::class, EloquentSupplierQuery::class);
        $this->app->bind(PartnerSearch::class, EloquentPartnerSearch::class);
        $this->app->bind(PaymentTermQuery::class, EloquentPaymentTermQuery::class);

        if (! $this->app->bound(UserDirectoryGateway::class)) {
            $this->app->bind(
                UserDirectoryGateway::class,
                static fn ($app): UserDirectoryGateway => (bool) $app['config']->get('partners.user_directory_fallback', true)
                    && $app->bound(UserDirectory::class)
                    ? $app->make(BaseUserDirectory::class)
                    : new NullUserDirectory
            );
        }
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'partners');
        $this->loadTranslationsFrom($root.'/resources/lang', 'partners');

        Event::listen(UserDeactivated::class, [UnassignDeactivatedSalesRep::class, 'handle']);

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
            $this->commands([SyncPartnerPermissions::class, PurgePartnerImports::class]);
            Schedule::command(PurgePartnerImports::class)->hourly();
        }
    }
}
