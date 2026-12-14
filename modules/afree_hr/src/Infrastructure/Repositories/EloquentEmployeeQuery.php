<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Repositories;
use Afree\Hr\Contracts\Dto\EmployeeSummary;
use Afree\Hr\Contracts\Services\EmployeeQuery;
use Afree\Hr\Infrastructure\Models\Employee;
final class EloquentEmployeeQuery implements EmployeeQuery {
 public function find(string $organizationId,string $employeeId): ?EmployeeSummary { $e=Employee::query()->where('organization_id',$organizationId)->find($employeeId); return $e?$this->toSummary($e):null; }
 public function findActiveForUser(int $userId,string $organizationId): ?EmployeeSummary { $e=Employee::query()->where('organization_id',$organizationId)->where('user_id',$userId)->where('status',Employee::STATUS_ACTIVE)->first(); return $e?$this->toSummary($e):null; }
 private function toSummary(Employee $e):EmployeeSummary { return new EmployeeSummary((string)$e->id,(string)$e->organization_id,(string)$e->employee_number,(string)$e->first_name,(string)$e->last_name,(string)$e->status,$e->job_position_id===null?null:(string)$e->job_position_id); }
}
