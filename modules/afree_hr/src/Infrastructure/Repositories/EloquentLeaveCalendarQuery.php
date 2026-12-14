<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Repositories;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
use Afree\Hr\Infrastructure\Models\LeaveRequest;
use DateTimeImmutable;
use InvalidArgumentException;

final class EloquentLeaveCalendarQuery implements LeaveCalendarQuery
{
    public function forEmployees(string $organizationId, array $employeeIds, string $from, string $to): array
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($start === false || $end === false
            || $start->format('Y-m-d') !== $from
            || $end->format('Y-m-d') !== $to
            || $end < $start) {
            throw new InvalidArgumentException('La période du calendrier doit être au format YYYY-MM-DD et valide.');
        }
        if ($employeeIds === []) {
            return [];
        }

        return LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('employee_id', array_values(array_unique($employeeIds)))
            ->where('status', 'approved')
            ->where('starts_on', '<=', $to)
            ->where('ends_on', '>=', $from)
            ->orderBy('starts_on')
            ->get(['employee_id', 'starts_on', 'ends_on'])
            ->map(static fn (LeaveRequest $request): LeaveCalendarEntry => new LeaveCalendarEntry(
                $request->employee_id,
                $request->starts_on->toDateString(),
                $request->ends_on->toDateString(),
            ))
            ->all();
    }
}
