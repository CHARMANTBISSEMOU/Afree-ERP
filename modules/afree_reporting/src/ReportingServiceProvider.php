<?php

declare(strict_types=1);

namespace Afree\Reporting;

use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Reporting\Console\SyncReportingPermissions;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRuleSettingRepository;
use Afree\Reporting\Listeners\RecordPaymentReceived;
use Afree\Reporting\Listeners\RecordStockLevelLow;
use Afree\Reporting\Testing\FakePaymentReceived;
use Afree\Reporting\Listeners\RecordOrderValidated;
use Afree\Reporting\Testing\FakeOrderValidated;
use Afree\Reporting\Listeners\RecordInvoiceIssued;
use Afree\Reporting\Testing\FakeInvoiceIssued;
use Afree\Reporting\Listeners\RecordStockMovementRecorded;
use Afree\Reporting\Testing\FakeStockMovementRecorded;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ReportingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_reporting';
    // Raccord au Pilotage déjà activable dans le catalogue de l’interface du socle.
    public const CATALOG_ID = 'afree_reports';

    public function register(): void
    {
        $this->app->bind(AlertRepository::class, DatabaseAlertRepository::class);
        $this->app->bind(AlertRuleSettingRepository::class, DatabaseAlertRuleSettingRepository::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'reporting');
        // Stocks est facultatif : ajouter un écouteur n’installe pas le module source.
        Event::listen(StockLevelLow::class, RecordStockLevelLow::class);

        if (class_exists(StockMovementRecorded::class)) {
            Event::listen(StockMovementRecorded::class, RecordStockMovementRecorded::class);
        }

        if (class_exists(PaymentReceived::class)) {
            Event::listen(PaymentReceived::class, RecordPaymentReceived::class);
        }

        if (class_exists(InvoiceIssued::class)) {
            Event::listen(InvoiceIssued::class, RecordInvoiceIssued::class);
        }

        // Recette uniquement : aucun evenement reel de Facturation ne sera simule en production.
        if ($this->app->environment('testing')) {
            Event::listen(FakePaymentReceived::class, RecordPaymentReceived::class);
            Event::listen(FakeOrderValidated::class, RecordOrderValidated::class);
            Event::listen(FakeInvoiceIssued::class, RecordInvoiceIssued::class);
            Event::listen(FakeStockMovementRecorded::class, RecordStockMovementRecorded::class);
        }

        // Routes chargées dans boot(), comme le module Partenaires : elles passent avant la route générique d'aperçu du socle.
        if (! $this->app->routesAreCached()) {
            foreach (glob($root.'/routes/web/*.php') ?: [] as $file) {
                Route::middleware('web')->group($file);
            }
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncReportingPermissions::class]);
        }
    }
}
