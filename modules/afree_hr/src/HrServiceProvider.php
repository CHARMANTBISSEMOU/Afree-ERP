<?php

declare(strict_types=1);

namespace Afree\Hr;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Infrastructure\PendingEmployeeLookup;
use Illuminate\Support\ServiceProvider;

final class HrServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_hr';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/hr.php', 'hr');

        // Provisoire : remplacé par l'implémentation fournie par M1.
        $this->app->bind(EmployeeLookup::class, PendingEmployeeLookup::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'hr');
        $this->loadTranslationsFrom($root.'/resources/lang', 'hr');
        $this->loadRoutesFrom($root.'/routes/web.php');
        $this->loadRoutesFrom($root.'/routes/api.php');
    }
}
