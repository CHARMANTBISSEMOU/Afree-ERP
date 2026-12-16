<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DashboardSeries
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    /**
     * Invoices/orders use the same cohort as the cards. Receipts follow their actual recording date,
     * regardless of the invoice's issue date (also includes payments not allocated to an invoice).
     *
     * @return list<array{label: string, date_from: string, date_to: string, invoiced: ?int, received: ?int, orders: ?int}>
     */
    public function build(string $organizationId, ReportFilter $filter, ReportResult $invoices, ReportResult $sales): array
    {
        $timezone = new DateTimeZone($filter->timezone);
        $utc = new DateTimeZone('UTC');
        // Partition calendar days independently of 23/25-hour days and skipped local midnights.
        $from = new DateTimeImmutable($filter->dateFrom, $utc);
        $last = new DateTimeImmutable($filter->dateTo, $utc);
        $labelFormat = $from->format('Y') === $last->format('Y') ? 'd/m' : 'd/m/Y';
        $days = (int) $from->diff($last)->days + 1;
        $span = max(1, (int) ceil($days / 24));
        $receiptsAvailable = in_array('afree_billing', $this->modules->activeModuleIds($organizationId), true)
            && Schema::hasTable('reporting_fact_payments');
        $points = [];
        $ends = [];

        for ($offset = 0; $offset < $days; $offset += $span) {
            $start = $from->modify('+'.$offset.' days');
            $end = $from->modify('+'.(min($days, $offset + $span) - 1).' days');
            $points[] = [
                'label' => $start == $end ? $start->format($labelFormat) : $start->format($labelFormat).' – '.$end->format($labelFormat),
                'date_from' => $start->format('Y-m-d'),
                'date_to' => $end->format('Y-m-d'),
                'invoiced' => $invoices->isSourceUnavailable() ? null : 0,
                'received' => $receiptsAvailable ? 0 : null,
                'orders' => $sales->isSourceUnavailable() ? null : 0,
            ];
            $ends[] = (new DateTimeImmutable($end->modify('+1 day')->format('Y-m-d'), $timezone))->setTimezone($utc);
        }

        foreach (['invoiced' => $invoices->totalsByDate, 'orders' => $sales->totalsByDate] as $field => $daily) {
            foreach ($daily as $date => $total) {
                $index = intdiv((int) $from->diff(new DateTimeImmutable($date, $utc))->days, $span);
                $points[$index][$field] += $total;
            }
        }

        if ($receiptsAvailable) {
            foreach ($this->received($organizationId, $filter->currency, $filter->startUtc(), $ends) as $received) {
                $points[(int) $received->bucket]['received'] = (int) $received->total;
            }
        }

        return $points;
    }

    /** @param  list<DateTimeImmutable>  $ends */
    private function received(string $organizationId, string $currency, DateTimeImmutable $from, array $ends): iterable
    {
        // Older facts can have ISO timestamps with a T/offset on SQLite. Compare normalized UTC
        // instants and do not let the last fraction of a second slip into another bucket.
        $sqlite = DB::getDriverName() === 'sqlite';
        $stamp = $sqlite ? "julianday(occurred_at)" : 'occurred_at';
        $parameter = $sqlite ? 'julianday(?)' : 'CAST(? AS timestamp)';
        $cases = [];
        $bindings = [];
        foreach ($ends as $index => $end) {
            $cases[] = "WHEN {$stamp} < {$parameter} THEN {$index}";
            $bindings[] = $end->format('Y-m-d H:i:s');
        }

        return DB::table('reporting_fact_payments')
            ->where('organization_id', $organizationId)
            ->where('currency', $currency)
            ->whereRaw("{$stamp} >= {$parameter}", [$from->format('Y-m-d H:i:s')])
            ->whereRaw("{$stamp} < {$parameter}", [end($bindings)])
            ->selectRaw('CASE '.implode(' ', $cases).' END AS bucket, SUM(amount) AS total', $bindings)
            ->groupBy('bucket')
            ->get();
    }
}
