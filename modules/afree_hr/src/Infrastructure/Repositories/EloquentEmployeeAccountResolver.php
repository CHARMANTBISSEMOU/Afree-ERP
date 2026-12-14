<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Repositories;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Support\Facades\DB;
final class EloquentEmployeeAccountResolver implements EmployeeAccountResolver {
 public function findEmployeeIdByUserId(int $userId,string $organizationId): ?string { return Employee::query()->where('organization_id',$organizationId)->where('user_id',$userId)->where('status',Employee::STATUS_ACTIVE)->whereExists(fn($q)=>$q->selectRaw('1')->from('base_memberships')->whereColumn('base_memberships.user_id','hr_employees.user_id')->whereColumn('base_memberships.organization_id','hr_employees.organization_id')->where('base_memberships.active',true))->value('id'); }
}
