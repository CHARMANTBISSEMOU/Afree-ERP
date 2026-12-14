<?php

declare(strict_types=1);

namespace Afree\Reporting;

use Afree\Reporting\Console\SyncReportingPermissions;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRuleSettingRepository;
use Afree\Reporting\Listeners\RecordPaymentReceived;
use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ReportingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_reporting';

    public function register(): void
    {
        $this->app->bind(AlertRepository::class, DatabaseAlertRepository::class);
        $this->app->bind(AlertRuleSettingRepository::class, DatabaseAlertRuleSettingRepository::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');

        // Recette uniquement : aucun evenement reel de Facturation ne sera simule en production.
        if ($this->app->environment('testing')) {
            Event::listen(FakePaymentReceived::class, RecordPaymentReceived::class);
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
