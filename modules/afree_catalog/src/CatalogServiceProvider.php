<?php
declare(strict_types=1);

namespace Afree\Catalog;

use Afree\Catalog\Contracts\Services\{BarcodeProductQuery, ProductQuery, PriceResolver, TaxRateQuery, UnitQuery};
use Afree\Catalog\Contracts\Services\CounterProductQuery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CatalogQueries::class);
        $this->app->singleton(CounterProductQuery::class, DatabaseCounterProducts::class);
        foreach ([ProductQuery::class, BarcodeProductQuery::class, PriceResolver::class, TaxRateQuery::class, UnitQuery::class] as $contract) {
            $this->app->alias(CatalogQueries::class, $contract);
        }
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../migrations');
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCatalogPermissions::class]);
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'catalog');
        if (!$this->app->routesAreCached()) {
            foreach (['web', 'api'] as $file) {
                Route::middleware('web')->group(__DIR__.'/../routes/'.$file.'.php');
            }
        }
    }
}
