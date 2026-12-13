<?php
declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

use Afree\Hr\Contracts\Dto\EmployeeSummary;

interface EmployeeQuery
{
    /** Returns an employee only when it belongs to the supplied organization. */
    public function find(string $organizationId, string $employeeId): ?EmployeeSummary;

    /** @return list<EmployeeSummary> */
    public function forOrganization(string $organizationId): array;
}
