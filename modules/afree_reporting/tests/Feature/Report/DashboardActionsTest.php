<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

use Afree\Reporting\Application\Dashboard\DashboardActions;
use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\LowStockRule;
use Afree\Reporting\Domain\Alert\OverdueInvoiceRule;
use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DashboardActionsTest extends TestCase
{
    use RefreshDatabase;
    use ReportingTestHelpers;

    public function test_dashboard_actions_only_render_active_scoped_alerts_and_cap_each_group(): void
    {
        $org = $this->organization(activeSources: ['afree_inventory', 'afree_billing']);
        $other = $this->organization(activeSources: ['afree_inventory', 'afree_billing']);
        $user = $this->memberWith($org, ['reporting.dashboard.read', 'reporting.alert.read']);
        $this->actAs($user, $org);
        $this->withoutVite();
        $repo = app(AlertRepository::class);

        for ($i = 1; $i <= 4; $i++) {
            $this->travelTo(now()->startOfDay()->addHours($i));
            $repo->createIfAbsent(new AlertCandidate(LowStockRule::CODE, $org, 'sku-'.$i, 'Stock d’article '.$i));
        }
        $repo->createIfAbsent(new AlertCandidate(LowStockRule::CODE, $other, 'foreign', 'Stock étranger'));
        $repo->createIfAbsent(new AlertCandidate(OverdueInvoiceRule::CODE, $org, 'closed', 'Facture clôturée'));
        $repo->close($org, OverdueInvoiceRule::CODE, 'closed');
        $repo->createIfAbsent(new AlertCandidate(OverdueInvoiceRule::CODE, $org, 'one', 'Facture <b>F-1</b>'));
        DB::table('reporting_alerts')->where('organization_id', $org)->where('source_id', 'one')->update(['status' => 'acknowledged']);

        $actions = app(DashboardActions::class)->build($org, $user->id);
        $this->assertNotNull($actions);
        $this->assertSame([1, 4], array_column($actions['groups'], 'count'));
        $this->assertSame(['Stock d’article 4', 'Stock d’article 3', 'Stock d’article 2'], $actions['groups'][1]['rows']);
        $this->assertSame(['Facture <b>F-1</b>'], $actions['groups'][0]['rows']);
        $html = view('reporting::dashboards.actions', compact('actions'))->render();
        $this->assertStringContainsString('Facture &lt;b&gt;F-1&lt;/b&gt;', $html);
        $this->assertStringContainsString('3 sur 4', $html);
        $this->assertStringNotContainsString('Stock étranger', $html);
        $this->assertStringNotContainsString('Facture clôturée', $html);
        $this->assertNotNull($actions['link']);
        $this->get($actions['link'])->assertOk();
    }

    public function test_dashboard_actions_distinguish_zero_from_unavailable_and_require_permission(): void
    {
        $org = $this->organization(activeSources: ['afree_billing']);
        $reader = $this->memberWith($org, ['reporting.dashboard.read', 'reporting.alert.read']);
        $dashboardOnly = $this->memberWith($org, ['reporting.dashboard.read']);
        $alertOnlyWithoutModule = $this->memberWith($org, ['reporting.alert.read'], false);

        $service = app(DashboardActions::class);
        $this->assertNull($service->build($org, $dashboardOnly->id));
        $this->assertNull($service->build($org, $alertOnlyWithoutModule->id));
        $actions = $service->build($org, $reader->id);
        $this->assertNotNull($actions);
        $this->assertSame([0, null], array_column($actions['groups'], 'count'));

        $html = view('reporting::dashboards.actions', compact('actions'))->render();
        $this->assertStringContainsString('Données indisponibles', $html);
        $this->assertStringContainsString('Aucune alerte active enregistrée', $html);
    }
}
