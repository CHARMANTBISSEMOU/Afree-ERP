<?php
declare(strict_types=1);

namespace Afree\Hr\Tests\Contract\Fakes;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Contracts\Services\LeaveCalendarQuery;

final class InMemoryLeaveCalendarQuery implements LeaveCalendarQuery
{
    /** @var list<LeaveCalendarEntry> */
    private array $entries = [];

    public function add(LeaveCalendarEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    public function approvedBetween(string $organizationId, string $from, string $to, ?string $teamId = null): array
    {
        return array_values(array_filter($this->entries, static fn (LeaveCalendarEntry $entry): bool =>
            $entry->organizationId === $organizationId
            && $entry->status === 'approved'
            && $entry->startsOn <= $to
            && $entry->endsOn >= $from
            && ($teamId === null || $entry->teamId === $teamId)
        ));
    }
}
