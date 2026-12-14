<?php

declare(strict_types=1);
namespace Afree\Hr;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Contracts\Services\EmployeeQuery;
use Afree\Hr\Infrastructure\Repositories\EloquentEmployeeAccountResolver;
use Afree\Hr\Infrastructure\Repositories\EloquentEmployeeQuery;
use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Infrastructure\AttendanceEmployeeLookup;
use Afree\Hr\Application\Leave\EmployeeScope;
use Afree\Hr\Infrastructure\TeamEmployeeScope;
use Illuminate\Support\ServiceProvider;
final class HrServiceProvider extends ServiceProvider {
 public const MODULE_ID='afree_hr';
 public function register(): void { $this->mergeConfigFrom(dirname(__DIR__).'/config/hr.php','hr'); $this->app->bind(EmployeeAccountResolver::class,EloquentEmployeeAccountResolver::class); $this->app->bind(EmployeeQuery::class,EloquentEmployeeQuery::class); $this->app->bind(EmployeeLookup::class,AttendanceEmployeeLookup::class); $this->app->bind(EmployeeScope::class,TeamEmployeeScope::class); }
 public function boot(): void { $root=dirname(__DIR__); $this->loadMigrationsFrom($root.'/migrations'); $this->loadViewsFrom($root.'/resources/views','hr'); $this->loadTranslationsFrom($root.'/resources/lang','hr'); $this->loadRoutesFrom($root.'/routes/web.php'); $this->loadRoutesFrom($root.'/routes/api.php'); }
}
