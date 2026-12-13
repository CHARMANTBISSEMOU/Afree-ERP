<?php

declare(strict_types=1);

namespace Afree\Reporting;

use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Illuminate\Support\ServiceProvider;

final class ReportingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_reporting';

    public function register(): void
    {
        $this->app->bind(AlertRepository::class, DatabaseAlertRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/migrations');
    }
}
