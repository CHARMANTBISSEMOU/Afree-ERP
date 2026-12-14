<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure;

use Afree\Hr\Application\Attendance\EmployeeLookup;

/** Provisoire, jusqu'au service de M1 : aucun compte n'est lié, donc tout pointage est refusé. */
final class PendingEmployeeLookup implements EmployeeLookup
{
    public function employeeIdForUser(int $userId, string $organizationId): ?string
    {
        return null;
    }

    public function existsInOrganization(string $employeeId, string $organizationId): bool
    {
        return false;
    }
}
