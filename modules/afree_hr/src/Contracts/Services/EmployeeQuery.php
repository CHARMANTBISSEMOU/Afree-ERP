<?php

declare(strict_types=1);
namespace Afree\Hr\Contracts\Services;
use Afree\Hr\Contracts\Dto\EmployeeSummary;
interface EmployeeQuery { public function find(string $organizationId,string $employeeId): ?EmployeeSummary; public function findActiveForUser(int $userId,string $organizationId): ?EmployeeSummary; }
