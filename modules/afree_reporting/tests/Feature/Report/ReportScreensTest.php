<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Reporting\Security\ReportingGate;
use Afree\Reporting\Tests\ReportingTestCase;
use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;

final class ReportScreensTest extends ReportingTestCase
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

    public function test_reports_index_and_detail_override_preview_and_show_distinct_invoiced_paid_remaining(): void
    {
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN, ReportingGate::PERMISSION_EXPORT_RUN]);
        $this->actAs($user, $this->org);

        $this->get('/espace/afree_reports/rapports')
            ->assertOk()
            ->assertSee('Rapports et exports')
            ->assertSee('Rapport de ventes')
            ->assertSee('Suivi des factures et paiements');

        $this->get('/espace/afree_reporting/rapports')
            ->assertOk()
            ->assertSee('Rapports et exports');

        $this->get('/espace/afree_reports/rapports/invoices_payments')
            ->assertOk()
            ->assertSee('Suivi des factures et paiements')
            ->assertSee('50 000 FCFA')
            ->assertSee('20 000 FCFA')
            ->assertSee('30 000 FCFA')
            ->assertSee('Exporter en CSV')
            ->assertSee('Exporter en PDF');
    }

    public function test_demo_reports_do_not_link_to_source_documents(): void
    {
        $user = $this->memberWith($this->org, [
            ReportingGate::PERMISSION_REPORT_RUN, ModuleLifecycle::permission('afree_sales'),
            'sales.order.read', 'billing.invoice.read',
        ]);
        $this->actAs($user, $this->org);

        $this->get('/espace/afree_reports/rapports/sales')
            ->assertOk()
            ->assertSee('École Les Acacias')
            ->assertDontSee('data-source-document', false);
        $this->get('/espace/afree_reports/rapports/invoices_payments')
            ->assertOk()
            ->assertSee('50 000 FCFA')
            ->assertDontSee('data-source-document', false);
    }

    public function test_active_empty_period_shows_zero_while_unavailable_source_never_shows_zero(): void
    {
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);

        // Source active, période sans aucune donnée : doit afficher 0 et masquer les boutons d'export.
        $this->get('/espace/afree_reports/rapports/sales?date_from=2020-01-01&date_to=2020-01-31&timezone=Africa/Douala')
            ->assertOk()
            ->assertSee('Source active — aucun résultat sur la période (0)')
            ->assertSee('0 FCFA')
            ->assertDontSee('Exporter en CSV')
            ->assertDontSee('Exporter en PDF');

        // Source désactivée : doit afficher "Données indisponibles", jamais 0 FCFA.
        $this->setModuleState($this->org, 'afree_sales', 'installed');
        $this->get('/espace/afree_reports/rapports/sales')
            ->assertOk()
            ->assertSee('Données indisponibles')
            ->assertDontSee('0 FCFA');
    }

    public function test_an_active_source_without_a_projection_never_displays_fictitious_amounts(): void
    {
        config(['reporting.data_mode' => 'facts']);
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);

        foreach (['sales', 'invoices_payments'] as $code) {
            $this->get('/espace/afree_reports/rapports/'.$code)
                ->assertOk()
                ->assertSee('Données indisponibles')
                ->assertDontSee('75 000 FCFA')
                ->assertDontSee('École Les Acacias');
        }
    }

    public function test_access_requires_active_module_membership_and_report_permission(): void
    {
        $userWithoutPermission = $this->memberWith($this->org, []);
        $this->actAs($userWithoutPermission, $this->org)
            ->get('/espace/afree_reports/rapports')
            ->assertForbidden();

        $outsiderOrg = $this->organization();
        $outsider = $this->memberWith($outsiderOrg, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($outsider, $this->org)
            ->get('/espace/afree_reports/rapports')
            ->assertForbidden();

        $inactiveOrg = $this->organization(reportingActive: false);
        $inactiveMember = $this->memberWith($inactiveOrg, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($inactiveMember, $inactiveOrg)
            ->get('/espace/afree_reports/rapports')
            ->assertNotFound();
    }

    public function test_screen_texts_follow_english_locale(): void
    {
        $user = $this->memberWith($this->org, [ReportingGate::PERMISSION_REPORT_RUN]);
        $this->actAs($user, $this->org);
        $this->app->setLocale('en');

        $this->get('/espace/afree_reports/rapports')
            ->assertOk()
            ->assertSee('Reports and exports')
            ->assertSee('Sales report')
            ->assertSee('Invoices and payments tracking');
    }
}
