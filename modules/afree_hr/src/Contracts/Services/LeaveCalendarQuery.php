<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;

interface LeaveCalendarQuery
{
    /**
     * Query approved absences only; callers must pass employee IDs already scoped for the viewer.
     *
     * @param  list<string>  $employeeIds
     * @return list<LeaveCalendarEntry>
     */
    public function forEmployees(
        string $organizationId,
        array $employeeIds,
        string $from,
        string $to,
    ): array;
}
