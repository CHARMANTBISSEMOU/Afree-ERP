<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Reporting\Contracts\Events\ReportGenerated;
use Afree\Reporting\Security\ReportingGate;
use Afree\Reporting\Tests\ReportingTestCase;
use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

final class ReportRunApiTest extends ReportingTestCase
{
    use RefreshDatabase;
    use ReportingTestHelpers;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('fr');
        config(['reporting.data_mode' => 'demo']);
        $this->org = $this->organization();
        $this->declareReportingPermissions();
    }

    public function test_run_endpoint_executes_report_persists_run_and_dispatches_event(): void
    {
        Event::fake([ReportGenerated::class]);

        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);

        $response = $this->postJson('/api/v1/reporting/reports/invoices_payments/run', [
            'date_from' => now()->startOfMonth()->format('Y-m-d'),
            'date_to' => now()->format('Y-m-d'),
            'timezone' => 'Africa/Douala',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.report_code', 'invoices_payments')
            ->assertJsonPath('data.organization_id', $this->org)
            ->assertJsonPath('data.summary.invoiced_total', 75000)
            ->assertJsonPath('data.summary.paid_total', 45000)
            ->assertJsonPath('data.summary.remaining_total', 30000);

        $runId = $response->json('data.run_id');
        $this->assertDatabaseHas('reporting_report_runs', [
            'id' => $runId,
            'organization_id' => $this->org,
            'report_code' => 'invoices_payments',
            'format' => 'screen',
            'status' => 'completed',
        ]);

        Event::assertDispatched(ReportGenerated::class, function (ReportGenerated $event) use ($runId): bool {
            return $event->runId === $runId
                && $event->organizationId === $this->org
                && $event->reportCode === 'invoices_payments';
        });
    }

    public function test_run_endpoint_validates_filters_unknown_code_and_permissions(): void
    {
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);

        $this->postJson('/api/v1/reporting/reports/sales/run', [
            'date_from' => '2026-12-20',
            'date_to' => '2026-12-01',
            'timezone' => 'Africa/Douala',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/reporting/reports/unknown_report/run')
            ->assertNotFound();

        $unauthorized = $this->memberWith($this->org, []);
        $this->actAs($unauthorized, $this->org)
            ->postJson('/api/v1/reporting/reports/sales/run')
            ->assertForbidden();
    }

    public function test_a_source_missing_is_not_counted_as_zero(): void
    {
        config(['reporting.data_mode' => 'facts']);
        $this->setModuleState($this->org, 'afree_billing', 'inactive');
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);
        $this->postJson('/api/v1/reporting/reports/invoices_payments/run')
            ->assertCreated()->assertJsonPath('data.source_status', 'unavailable')
            ->assertJsonPath('data.summary.invoiced_total', null);

        $this->setModuleState($this->org, 'afree_billing', 'active');
        $this->postJson('/api/v1/reporting/reports/invoices_payments/run')
            ->assertCreated()->assertJsonPath('data.source_status', 'active_empty')
            ->assertJsonPath('data.summary.invoiced_total', 0);
    }
}
