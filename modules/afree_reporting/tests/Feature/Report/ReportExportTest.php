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

final class ReportExportTest extends ReportingTestCase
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

    public function test_csv_and_pdf_exports_match_screen_filters_and_prevent_formula_injection(): void
    {
        config(['reporting.data_mode' => 'facts']);
        Event::fake([ReportGenerated::class]);

        Schema::create('reporting_fact_sales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('order_reference');
            $table->string('customer_label');
            $table->string('status');
            $table->integer('total_amount');
            $table->timestamp('occurred_at');
        });

        DB::table('reporting_fact_sales')->insert([
            [
                'id' => '00000000-0000-7000-8000-000000000010',
                'organization_id' => $this->org,
                'order_reference' => 'CMD-010',
                'customer_label' => '=HYPERLINK("http://evil.test","clic")',
                'status' => 'Validée',
                'total_amount' => 15000,
                'occurred_at' => '2026-12-06 09:00:00',
            ],
            [
                'id' => '00000000-0000-7000-8000-000000000011',
                'organization_id' => $this->org,
                'order_reference' => 'CMD-OUT',
                'customer_label' => 'Hors période',
                'status' => 'Validée',
                'total_amount' => 90000,
                'occurred_at' => '2026-11-15 09:00:00',
            ],
        ]);

        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN, ReportingGate::PERMISSION_EXPORT_RUN]);
        $this->actAs($user, $this->org);

        // Exécution écran avec filtre décembre : doit trouver 1 seule ligne.
        $runResponse = $this->postJson('/api/v1/reporting/reports/sales/run', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-10',
            'timezone' => 'Africa/Douala',
        ])->assertCreated()->assertJsonPath('data.row_count', 1);

        $runId = (string) $runResponse->json('data.run_id');

        // Export CSV avec le même run_id : reprend le même filtre et neutralise la formule CSV.
        $csvResponse = $this->get('/api/v1/reporting/reports/sales/export?format=csv&run_id='.$runId);
        $csvResponse->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $csvContent = $csvResponse->getContent();
        $this->assertIsString($csvContent);
        $this->assertStringContainsString('2026-12-01 → 2026-12-10 (Africa/Douala)', $csvContent);
        $this->assertStringContainsString("'=HYPERLINK", $csvContent);
        $this->assertStringNotContainsString('CMD-OUT', $csvContent);

        // Export PDF avec les mêmes filtres.
        $pdfResponse = $this->get('/api/v1/reporting/reports/sales/export?format=pdf&date_from=2026-12-01&date_to=2026-12-10&timezone=Africa/Douala');
        $pdfResponse->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith("%PDF-1.4\n", (string) $pdfResponse->getContent());

        Event::assertDispatched(ReportGenerated::class, 3);
    }

    public function test_export_requires_export_permission_and_blocks_cross_organization_run_id(): void
    {
        $readOnlyUser = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($readOnlyUser, $this->org)
            ->get('/api/v1/reporting/reports/sales/export?format=csv')
            ->assertForbidden();

        // L'organisation B crée une exécution, puis l'organisation A tente d'y accéder par run_id -> 404.
        $orgB = $this->organization();
        $userB = $this->memberWith($orgB, [ReportingGate::PERMISSION_REPORT_RUN, ReportingGate::PERMISSION_EXPORT_RUN]);
        $runIdOrgB = $this->actAs($userB, $orgB)
            ->postJson('/api/v1/reporting/reports/sales/run', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-12',
                'timezone' => 'Africa/Douala',
            ])->assertCreated()->json('data.run_id');

        $userA = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN, ReportingGate::PERMISSION_EXPORT_RUN]);
        $this->actAs($userA, $this->org)
            ->get('/api/v1/reporting/reports/sales/export?format=csv&run_id='.$runIdOrgB)
            ->assertNotFound();
    }

    public function test_export_rejects_unsupported_format(): void
    {
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN, ReportingGate::PERMISSION_EXPORT_RUN]);
        $this->actAs($user, $this->org)
            ->get('/api/v1/reporting/reports/sales/export?format=xlsx')
            ->assertUnprocessable();
    }
}
