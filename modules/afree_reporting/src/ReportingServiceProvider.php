<?php

declare(strict_types=1);

namespace Afree\Reporting;

use Afree\Reporting\Console\SyncReportingPermissions;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRuleSettingRepository;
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
