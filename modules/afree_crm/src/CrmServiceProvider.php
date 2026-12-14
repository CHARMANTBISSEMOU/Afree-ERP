<?php

declare(strict_types=1);

namespace Afree\Crm;

use Afree\Crm\Application\Opportunities\RecordOpportunityOutcome;
use Afree\Crm\Console\DispatchDueFollowupsCommand;
use Afree\Crm\Console\SyncCrmPermissions;
use Afree\Crm\Contracts\Services\OpportunityOutcomeRecorder;
use Afree\Crm\Contracts\Services\OpportunityQuery;
use Afree\Crm\Infrastructure\Queries\DatabaseOpportunityQuery;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class CrmServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_crm';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/crm.php', 'crm');

        // Contrats publics (docs/contracts.md) : les autres modules demandent l'interface.
        $this->app->bind(OpportunityQuery::class, DatabaseOpportunityQuery::class);
        $this->app->bind(OpportunityOutcomeRecorder::class, RecordOpportunityOutcome::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'crm');
        $this->loadTranslationsFrom($root.'/resources/lang', 'crm');

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($root.'/routes/web.php');
            Route::middleware('web')->group($root.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCrmPermissions::class, DispatchDueFollowupsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('crm:dispatch-followups')->everyMinute()->withoutOverlapping();
        });
    }
}
