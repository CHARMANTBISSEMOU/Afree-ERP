<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DashboardSeriesTest extends TestCase
{
    use RefreshDatabase;
    use ReportingTestHelpers;

    public function test_web_chart_uses_real_facts_by_organization_currency_and_local_dates_even_in_demo_mode(): void
    {
        $this->withoutVite();
        config(['reporting.data_mode' => 'demo']);
        $org = $this->organization();
        $other = $this->organization();
        $this->actAs($this->memberWith($org, ['reporting.dashboard.read', 'reporting.kpi.read']), $org);

        $this->fact('invoices', 'invoice_id', $org, 'EUR', '2026-11-29 07:00:00', 10550, ['issued_on' => '2026-12-01']);
        $this->fact('invoices', 'invoice_id', $org, 'EUR', '2026-12-02 18:00:00', 5000);
        $this->fact('invoices', 'invoice_id', $org, 'XAF', '2026-12-02 18:00:00', 1_000_000);
        $this->fact('sales', 'order_id', $org, 'EUR', '2026-11-30 23:00:00', 15550);
        $this->fact('sales', 'order_id', $other, 'EUR', '2026-12-01 10:00:00', 777);
        $this->fact('payments', 'payment_id', $org, 'EUR', '2026-12-01T23:00:00Z', 3210);
        $this->fact('payments', 'payment_id', $org, 'EUR', '2026-11-30 22:59:59', 9000);
        $this->fact('payments', 'payment_id', $org, 'EUR', '2026-12-02 23:00:00', 9876);
        $this->fact('payments', 'payment_id', $other, 'EUR', '2026-12-01 00:00:00', 1111);
        $this->fact('payments', 'payment_id', $org, 'XAF', '2026-12-01 00:00:00', 2222);

        $query = '?date_from=2026-12-01&date_to=2026-12-02&timezone=Africa%2FDouala&currency=EUR';
        $this->get('/espace/afree_reports/tableau-de-bord'.$query)
            ->assertOk()
            ->assertViewHas('series', [
                ['label' => '01/12', 'date_from' => '2026-12-01', 'date_to' => '2026-12-01', 'invoiced' => 10550, 'received' => 0, 'orders' => 1],
                ['label' => '02/12', 'date_from' => '2026-12-02', 'date_to' => '2026-12-02', 'invoiced' => 5000, 'received' => 3210, 'orders' => 0],
            ])
            ->assertViewHas('data', fn (array $data): bool => $data['values']['invoiced_total'] === 15550
                && $data['values']['orders_count'] === 1 && $data['values']['paid_total'] === 0);

        $this->getJson('/api/v1/reporting/kpis'.$query)->assertOk()
            ->assertJsonPath('data.values.invoiced_total', 0)
            ->assertJsonMissingPath('data.series');
    }

    public function test_web_chart_bounds_buckets_and_preserves_unavailable_vs_active_zero(): void
    {
        $this->withoutVite();
        $org = $this->organization(activeSources: ['afree_sales']);
        $this->actAs($this->memberWith($org, ['reporting.dashboard.read']), $org);

        $query = '?date_from=2025-01-01&date_to=2026-12-31';
        $this->get('/espace/afree_reports/tableau-de-bord'.$query)
            ->assertOk()->assertViewHas('series', function (array $points): bool {
                self::assertLessThanOrEqual(24, count($points));
                self::assertSame('2025-01-01', $points[0]['date_from']);
                self::assertSame('2026-12-31', end($points)['date_to']);
                self::assertSame([null], array_unique(array_column($points, 'invoiced')));
                self::assertSame([null], array_unique(array_column($points, 'received')));
                self::assertSame([0], array_unique(array_column($points, 'orders')));

                return true;
            });
    }

    private function fact(string $type, string $identity, string $organizationId, string $currency, string $timestamp, int $amount, array $extra = []): void
    {
        DB::table('reporting_fact_'.$type)->insert([
            'organization_id' => $organizationId,
            'event_id' => (string) Str::uuid(),
            $identity => (string) Str::uuid(),
            'occurred_at' => $timestamp,
            'amount' => $amount,
            'currency' => $currency,
        ] + $extra);
    }
}
