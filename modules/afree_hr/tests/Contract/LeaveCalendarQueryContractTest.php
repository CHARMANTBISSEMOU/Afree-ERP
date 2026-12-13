<?php
declare(strict_types=1);

namespace Afree\Hr\Tests\Contract;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Tests\Contract\Fakes\InMemoryLeaveCalendarQuery;
use PHPUnit\Framework\TestCase;

final class LeaveCalendarQueryContractTest extends TestCase
{
    public function test_calendar_filters_organization_status_and_inclusive_period_overlap(): void
    {
        $query = new InMemoryLeaveCalendarQuery();
        $query->add(new LeaveCalendarEntry('l1', 'org-a', 'e1', '2026-12-10', '2026-12-15', 'approved'));
        $query->add(new LeaveCalendarEntry('l2', 'org-b', 'e2', '2026-12-10', '2026-12-15', 'approved'));
        $query->add(new LeaveCalendarEntry('l3', 'org-a', 'e3', '2026-12-10', '2026-12-15', 'pending'));
        $query->add(new LeaveCalendarEntry('l4', 'org-a', 'e4', '2026-12-20', '2026-12-22', 'approved'));
        $query->add(new LeaveCalendarEntry('l5', 'org-a', 'e5', '2026-12-18', '2026-12-20', 'approved'));

        self::assertSame(['l1', 'l5'], array_map(
            static fn (LeaveCalendarEntry $entry): string => $entry->id,
            $query->approvedBetween('org-a', '2026-12-12', '2026-12-18'),
        ));
    }

    public function test_calendar_can_be_scoped_to_a_team_inside_an_organization(): void
    {
        $query = new InMemoryLeaveCalendarQuery();
        $query->add(new LeaveCalendarEntry('team-a', 'org-a', 'e1', '2026-12-10', '2026-12-15', 'approved', null, 'team-a'));
        $query->add(new LeaveCalendarEntry('team-b', 'org-a', 'e2', '2026-12-10', '2026-12-15', 'approved', null, 'team-b'));
        $query->add(new LeaveCalendarEntry('other-org', 'org-b', 'e3', '2026-12-10', '2026-12-15', 'approved', null, 'team-a'));

        self::assertSame(['team-a'], array_map(
            static fn (LeaveCalendarEntry $entry): string => $entry->id,
            $query->approvedBetween('org-a', '2026-12-12', '2026-12-18', 'team-a'),
        ));
    }
}
