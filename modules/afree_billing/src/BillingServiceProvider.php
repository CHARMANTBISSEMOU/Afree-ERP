<?php

declare(strict_types=1);

namespace Afree\Billing;

use Afree\Billing\Application\IssueInvoiceFromDeliveredOrder;
use Afree\Billing\Application\Ports\InvoiceWriter;
use Afree\Billing\Contracts\Services\InvoiceIssuer;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Infrastructure\DatabaseInvoiceRepository;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(InvoiceQuery::class, DatabaseInvoiceRepository::class);
        $this->app->bind(InvoiceWriter::class, DatabaseInvoiceRepository::class);
        $this->app->bind(InvoiceIssuer::class, IssueInvoiceFromDeliveredOrder::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
    }
}
