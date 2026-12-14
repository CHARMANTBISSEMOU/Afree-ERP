<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Reporting\Contracts\Events\ReportGenerated;
use Afree\Reporting\Security\ReportingGate;
use Afree\Reporting\Tests\ReportingTestCase;
use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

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

    public function test_invoices_report_reads_fact_table_ignores_drafts_and_isolates_organizations(): void
    {
        config(['reporting.data_mode' => 'facts']);
        Schema::create('reporting_fact_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('invoice_number');
            $table->string('customer_label');
            $table->string('status');
            $table->integer('net_amount');
            $table->integer('allocated_paid_amount');
            $table->timestamp('issued_at');
        });

        $otherOrg = $this->organization();
        $issuedAt = '2026-12-05 10:00:00';

        DB::table('reporting_fact_invoices')->insert([
            [
                'id' => '00000000-0000-7000-8000-000000000001',
                'organization_id' => $this->org,
                'invoice_number' => 'FAC-001',
                'customer_label' => 'École Les Acacias',
                'status' => 'issued',
                'net_amount' => 50000,
                'allocated_paid_amount' => 20000,
                'issued_at' => $issuedAt,
            ],
            [
                'id' => '00000000-0000-7000-8000-000000000002',
                'organization_id' => $this->org,
                'invoice_number' => 'BROUILLON-002',
                'customer_label' => 'Client Brouillon',
                'status' => 'draft',
                'net_amount' => 999999,
                'allocated_paid_amount' => 0,
                'issued_at' => $issuedAt,
            ],
            [
                'id' => '00000000-0000-7000-8000-000000000003',
                'organization_id' => $otherOrg,
                'invoice_number' => 'FAC-AUTRE',
                'customer_label' => 'Autre Entreprise',
                'status' => 'issued',
                'net_amount' => 888888,
                'allocated_paid_amount' => 888888,
                'issued_at' => $issuedAt,
            ],
        ]);

        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);

        $this->postJson('/api/v1/reporting/reports/invoices_payments/run', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-12',
            'timezone' => 'Africa/Douala',
        ])->assertCreated()
            ->assertJsonPath('data.row_count', 1)
            ->assertJsonPath('data.summary.invoiced_total', 50000)
            ->assertJsonPath('data.summary.paid_total', 20000)
            ->assertJsonPath('data.summary.remaining_total', 30000);
    }
}
