<?php

declare(strict_types=1);

namespace Afree\Billing;

use Afree\Billing\Application\Invoice\CreateInvoiceFromDelivery;
use Afree\Billing\Console\DetectOverdueInvoices;
use Afree\Billing\Console\SyncBillingPermissions;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Http\Middleware\BillingApiProblemResponses;
use Afree\Billing\Infrastructure\Repositories\EloquentInvoiceQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentReceivablesQuery;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel as FoundationHttpKernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_billing';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/billing.php', 'billing');
        $this->app->bind(InvoiceQuery::class, EloquentInvoiceQuery::class);
        $this->app->bind(PaymentQuery::class, EloquentPaymentQuery::class);
        $this->app->bind(ReceivablesQuery::class, EloquentReceivablesQuery::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'billing');
        $this->loadTranslationsFrom($root.'/resources/lang', 'billing');

        if ($this->app->bound(HttpKernel::class)) {
            $kernel = $this->app->make(HttpKernel::class);
            if ($kernel instanceof FoundationHttpKernel) {
                $kernel->prependToMiddlewarePriority(BillingApiProblemResponses::class);
            }
        }

        if (! $this->app->routesAreCached()) {
            $this->loadRoutesFrom($root.'/routes/web.php');
            Route::middleware('api')->prefix('api/v1')->group($root.'/routes/api.php');
        }

        Event::listen(OrderDelivered::class, CreateInvoiceFromDelivery::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncBillingPermissions::class, DetectOverdueInvoices::class]);
        }
    }
}
