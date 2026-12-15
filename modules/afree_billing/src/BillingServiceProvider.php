<?php

declare(strict_types=1);

namespace Afree\Billing;

<<<<<<< HEAD
use Afree\Billing\Application\IssueInvoiceFromDeliveredOrder;
use Afree\Billing\Application\Ports\InvoiceWriter;
use Afree\Billing\Contracts\Services\InvoiceIssuer;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Infrastructure\DatabaseInvoiceRepository;
=======
use Afree\Billing\Application\Invoice\CreateInvoiceFromDelivery;
use Afree\Billing\Console\DetectOverdueInvoices;
use Afree\Billing\Console\SyncBillingPermissions;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentInvoiceQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentReceivablesQuery;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
<<<<<<< HEAD
    public function register(): void
    {
        $this->app->bind(InvoiceQuery::class, DatabaseInvoiceRepository::class);
        $this->app->bind(InvoiceWriter::class, DatabaseInvoiceRepository::class);
        $this->app->bind(InvoiceIssuer::class, IssueInvoiceFromDeliveredOrder::class);
=======
    public const MODULE_ID = 'afree_billing';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/billing.php', 'billing');
        $this->app->bind(InvoiceQuery::class, EloquentInvoiceQuery::class);
        $this->app->bind(PaymentQuery::class, EloquentPaymentQuery::class);
        $this->app->bind(ReceivablesQuery::class, EloquentReceivablesQuery::class);
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
<<<<<<< HEAD
=======
        $this->loadViewsFrom($root.'/resources/views', 'billing');

        if (! $this->app->routesAreCached()) {
            $this->loadRoutesFrom($root.'/routes/web.php');
            Route::middleware('api')->prefix('api/v1')->group($root.'/routes/api.php');
        }

        Event::listen(OrderDelivered::class, CreateInvoiceFromDelivery::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncBillingPermissions::class, DetectOverdueInvoices::class]);
        }
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
    }
}
