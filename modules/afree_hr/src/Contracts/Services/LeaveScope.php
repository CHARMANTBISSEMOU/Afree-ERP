<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

interface LeaveScope
{
    public function managesEmployee(int $managerUserId, string $organizationId, string $employeeId): bool;

    /** @return list<string> */
    public function managedEmployeeIds(int $managerUserId, string $organizationId): array;
}
