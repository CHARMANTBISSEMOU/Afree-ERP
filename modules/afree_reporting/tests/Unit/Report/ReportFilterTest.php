<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportRuleViolation;
use Afree\Reporting\Tests\ReportingTestCase;

final class ReportFilterTest extends ReportingTestCase
{
    public function test_it_normalizes_dates_and_converts_bounds_to_utc(): void
    {
        $filter = ReportFilter::fromArray([
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-12',
            'timezone' => 'Africa/Douala',
        ]);

        $this->assertSame('2026-12-01', $filter->dateFrom);
        $this->assertSame('2026-12-12', $filter->dateTo);
        $this->assertSame('Africa/Douala', $filter->timezone);
        $this->assertSame('2026-11-30 23:00:00', $filter->startUtc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 22:59:59', $filter->endUtc()->format('Y-m-d H:i:s'));
    }

    public function test_it_rejects_inverted_period(): void
    {
        $this->expectException(ReportRuleViolation::class);
        ReportFilter::fromArray([
            'date_from' => '2026-12-15',
            'date_to' => '2026-12-10',
            'timezone' => 'UTC',
        ]);
    }

    public function test_it_rejects_unknown_timezone(): void
    {
        $this->expectException(ReportRuleViolation::class);
        ReportFilter::fromArray([
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-12',
            'timezone' => 'Mars/Olympus',
        ]);
    }
}
