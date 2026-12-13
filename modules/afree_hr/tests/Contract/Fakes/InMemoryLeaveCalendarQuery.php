<?php
declare(strict_types=1);
namespace Afree\Hr\Tests\Contract\Fakes;
use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
final class InMemoryLeaveCalendarQuery implements LeaveCalendarQuery
{
    /** @var list<LeaveCalendarEntry> */ private array $entries = [];
    public function add(LeaveCalendarEntry $entry): void { $this->entries[] = $entry; }
    public function approvedBetween(string $organizationId, string $from, string $to, ?string $teamId = null): array
    {
        return array_values(array_filter($this->entries, static fn (LeaveCalendarEntry $e): bool =>
            $e->organizationId === $organizationId && $e->status === 'approved' && $e->startsOn <= $to && $e->endsOn >= $from
        ));
    }
}
