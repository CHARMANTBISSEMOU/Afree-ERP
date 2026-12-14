<?php
declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;

interface LeaveCalendarQuery
{
    /** @return list<LeaveCalendarEntry> Approved leave overlapping the inclusive date range. */
    public function approvedBetween(string $organizationId, string $from, string $to, ?string $teamId = null): array;
}
