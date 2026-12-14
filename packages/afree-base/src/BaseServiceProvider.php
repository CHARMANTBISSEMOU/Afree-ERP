<?php
declare(strict_types=1);
namespace Afree\Base;
use Afree\Base\Contracts\Services\UserDirectory;
use Afree\Base\Identity\EloquentUserDirectory;
use Afree\Base\Identity\InitializeWorkspace;
use Afree\Base\Modules\ListModules;
use Afree\Base\Modules\ManifestRegistry;
use Afree\Base\Modules\SyncModulePermissions;
use Illuminate\Support\ServiceProvider;
final class BaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\Afree\Base\Ui\UiExtensionRegistry::class);
        $this->app->bind(UserDirectory::class, EloquentUserDirectory::class);

        $pilots = [];
        if ($this->app->environment('local', 'testing') && config('afree-module-providers.partners_pilot') === true) {
            $pilots['afree_partners'] = 'Afree\Partners\PartnersServiceProvider';
        }
        (new \Afree\Base\Modules\RepositoryProviders())->register($this->app, base_path('modules'), $pilots);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'afree');
        if ($this->app->runningInConsole()) {
            $this->commands([InitializeWorkspace::class, ListModules::class, SyncModulePermissions::class, \Afree\Base\Identity\StartLocalWorkspace::class]);
        }
    }
}
