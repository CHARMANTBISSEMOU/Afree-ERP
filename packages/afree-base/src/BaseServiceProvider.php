<?php
declare(strict_types=1);
namespace Afree\Base;
use Afree\Base\Identity\InitializeWorkspace;
use Afree\Base\Modules\ListModules;
use Illuminate\Support\ServiceProvider;
final class BaseServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'afree');
        if ($this->app->runningInConsole()) {
            $this->commands([InitializeWorkspace::class, ListModules::class, \Afree\Base\Identity\StartLocalWorkspace::class]);
        }
    }
}
