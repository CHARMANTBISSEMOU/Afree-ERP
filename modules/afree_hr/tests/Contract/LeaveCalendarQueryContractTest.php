<?php
declare(strict_types=1);
namespace Afree\Hr\Tests\Contract;
use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Tests\Contract\Fakes\InMemoryLeaveCalendarQuery;
use PHPUnit\Framework\TestCase;
final class LeaveCalendarQueryContractTest extends TestCase
{
    public function test_calendar_filters_organization_status_and_period_overlap(): void
    {
        $query = new InMemoryLeaveCalendarQuery();
        $query->add(new LeaveCalendarEntry('l1','org-a','e1','2026-12-10','2026-12-15','approved'));
        $query->add(new LeaveCalendarEntry('l2','org-b','e2','2026-12-10','2026-12-15','approved'));
        $query->add(new LeaveCalendarEntry('l3','org-a','e3','2026-12-10','2026-12-15','pending'));
        $query->add(new LeaveCalendarEntry('l4','org-a','e4','2026-12-20','2026-12-22','approved'));
        self::assertSame(['l1'], array_map(static fn ($e): string => $e->id, $query->approvedBetween('org-a','2026-12-12','2026-12-18')));
    }
}
