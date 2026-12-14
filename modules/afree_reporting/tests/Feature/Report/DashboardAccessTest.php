<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Report;

use Afree\Reporting\Tests\Support\ReportingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;
    use ReportingTestHelpers;

    public function test_dashboard_distinguishes_missing_sources_from_zero_and_checks_rights(): void
    {
        $this->withoutVite();
        config(['reporting.data_mode' => 'facts']);
        $org = $this->organization(activeSources: []);
        $this->actAs($this->memberWith($org, []), $org);
        $this->get('/espace/afree_reports/tableau-de-bord')->assertForbidden();
        $this->getJson('/api/v1/reporting/kpis')->assertForbidden();

        $this->actAs($this->memberWith($org, ['reporting.dashboard.read', 'reporting.kpi.read']), $org);
        $this->get('/espace/afree_reports/tableau-de-bord')->assertOk()->assertSee('Données indisponibles');
        $this->getJson('/api/v1/reporting/kpis')->assertOk()
            ->assertJsonPath('data.values.orders_count', null)
            ->assertJsonPath('data.values.stock_low_count', null);
        $this->getJson('/api/v1/reporting/kpis?currency%5B%5D=BAD')->assertUnprocessable();

        $this->setModuleState($org, 'afree_inventory', 'active');
        $this->getJson('/api/v1/reporting/kpis')->assertOk()
            ->assertJsonPath('data.values.stock_low_count', 0)
            ->assertJsonPath('data.sources.stock.state', 'active_empty');
    }
}
