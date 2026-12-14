<?php

declare(strict_types=1);

namespace Afree\Billing;

use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_billing';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/billing.php', 'billing');
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'billing');
        $this->loadRoutesFrom($root.'/routes/web.php');
    }
}