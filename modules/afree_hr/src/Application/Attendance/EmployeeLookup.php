<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Attendance;

/** Ce dont le pointage a besoin du dossier RH (bloc M1). */
interface EmployeeLookup
{
    /** Dossier RH lié au compte dans cette organisation, ou null s'il n'y en a pas. */
    public function employeeIdForUser(int $userId, string $organizationId): ?string;

    public function existsInOrganization(string $employeeId, string $organizationId): bool;
}
