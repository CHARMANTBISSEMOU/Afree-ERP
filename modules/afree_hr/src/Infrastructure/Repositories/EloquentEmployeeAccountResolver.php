<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Repositories;
use Afree\Base\Contracts\Services\UserDirectory;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Infrastructure\Models\Employee;
final class EloquentEmployeeAccountResolver implements EmployeeAccountResolver {
 public function __construct(private readonly UserDirectory $users) {}
 public function findEmployeeIdByUserId(int $userId,string $organizationId): ?string {
  if (!$this->users->existsInOrganization($organizationId,$userId)) { return null; }
  return Employee::query()->where('organization_id',$organizationId)->where('user_id',$userId)->where('status',Employee::STATUS_ACTIVE)->value('id');
 }
}
