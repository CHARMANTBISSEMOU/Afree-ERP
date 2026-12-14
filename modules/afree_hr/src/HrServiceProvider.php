<?php

declare(strict_types=1);
namespace Afree\Hr;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Contracts\Services\EmployeeQuery;
use Afree\Hr\Infrastructure\Repositories\EloquentEmployeeAccountResolver;
use Afree\Hr\Infrastructure\Repositories\EloquentEmployeeQuery;
use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Infrastructure\AttendanceEmployeeLookup;
use Afree\Hr\Application\EventPublisher;
use Afree\Hr\Infrastructure\Events\LaravelEventPublisher;
use Afree\Hr\Application\UserDirectory;
use Afree\Hr\Infrastructure\Adapters\OrganizationContextUserDirectory;
use Afree\Hr\Contracts\Services\DepartmentQuery;
use Afree\Hr\Infrastructure\Queries\EloquentDepartmentQuery;
use Afree\Hr\Domain\DepartmentRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentDepartmentRepository;
use Afree\Hr\Domain\TeamRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamRepository;
use Afree\Hr\Domain\TeamMemberRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamMemberRepository;
use Afree\Hr\Application\Leave\EmployeeScope;
use Afree\Hr\Infrastructure\TeamEmployeeScope;
use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
use Afree\Hr\Infrastructure\Queries\EloquentLeaveCalendarQuery;
use Illuminate\Support\ServiceProvider;
final class HrServiceProvider extends ServiceProvider {
 public const MODULE_ID='afree_hr';
 public function register(): void { $this->mergeConfigFrom(dirname(__DIR__).'/config/hr.php','hr'); $this->app->bind(EmployeeAccountResolver::class,EloquentEmployeeAccountResolver::class); $this->app->bind(EmployeeQuery::class,EloquentEmployeeQuery::class); $this->app->bind(EmployeeLookup::class,AttendanceEmployeeLookup::class); $this->app->bind(EmployeeScope::class,TeamEmployeeScope::class); $this->app->bind(LeaveCalendarQuery::class,EloquentLeaveCalendarQuery::class); $this->app->bind(EventPublisher::class,LaravelEventPublisher::class); $this->app->bind(UserDirectory::class,OrganizationContextUserDirectory::class); $this->app->bind(DepartmentQuery::class,EloquentDepartmentQuery::class); $this->app->bind(DepartmentRepository::class,EloquentDepartmentRepository::class); $this->app->bind(TeamRepository::class,EloquentTeamRepository::class); $this->app->bind(TeamMemberRepository::class,EloquentTeamMemberRepository::class); }
 public function boot(): void { $root=dirname(__DIR__); $this->loadMigrationsFrom($root.'/migrations'); $this->loadViewsFrom($root.'/resources/views','hr'); $this->loadTranslationsFrom($root.'/resources/lang','hr'); $this->loadRoutesFrom($root.'/routes/web.php'); $this->loadRoutesFrom($root.'/routes/api.php'); }
}
