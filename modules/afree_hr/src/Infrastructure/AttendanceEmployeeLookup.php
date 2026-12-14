<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure;

use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Contracts\Services\EmployeeQuery;

final readonly class AttendanceEmployeeLookup implements EmployeeLookup
{
    public function __construct(private EmployeeAccountResolver $accounts, private EmployeeQuery $employees) {}

    public function employeeIdForUser(int $userId, string $organizationId): ?string
    {
        return $this->accounts->findEmployeeIdByUserId($userId, $organizationId);
    }

    public function existsInOrganization(string $employeeId, string $organizationId): bool
    {
        return $this->employees->find($organizationId, $employeeId)?->status === 'active';
    }
}
