<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InventoryAlertIntegrationTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_real_stock_event_reaches_pilotage_menu_with_correct_permissions_and_deduplication(): void
    {
        $org = $this->createOrganization();
        $url = route('afree.module.page', ['afree_reports', 'alertes']);
        $permissions = ['inventory.warehouse.manage', 'inventory.stock.read', ModuleLifecycle::permission('afree_reports')];
        $this->loginWithPermissions($org, $permissions);
        $this->get($url)->assertForbidden();
        $this->loginWithPermissions($org, [...$permissions, 'reporting.alert.read']);
        $this->get($url)->assertNotFound();
        $product = $this->createCatalogProduct($this->createCatalogUnit(), ['name' => 'Cahier A4']);
        $depotA = $this->postJson('/api/v1/inventory/warehouses', ['code' => 'A', 'name' => 'Dépôt A'])->assertCreated()->json('data.id');
        $depotB = $this->postJson('/api/v1/inventory/warehouses', ['code' => 'B', 'name' => 'Dépôt B'])->assertCreated()->json('data.id');
        $threshold = fn (string $warehouse, string $qty) => $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $product, 'warehouse_id' => $warehouse, 'alert_threshold' => $qty,
        ])->assertOk();
        $count = fn () => DB::table('reporting_alerts')->where('organization_id', $org)->count();
        $threshold($depotA, '5');
        self::assertSame(0, $count());
        foreach (['download', 'install', 'activate'] as $action) {
            app(ModuleLifecycle::class)->apply($org, 'afree_reports', $action);
        }
        $threshold($depotA, '0');
        self::assertSame(0, $count());
        $settings = app(AlertRuleSettingRepository::class);
        $settings->save(AlertRuleSetting::of($org, 'low_stock', '5', 0, false));
        $threshold($depotA, '5');
        self::assertSame(0, $count());
        $settings->save(AlertRuleSetting::of($org, 'low_stock', '5', 0, true));
        $threshold($depotA, '5');
        $threshold($depotA, '5');
        self::assertSame(1, $count());
        $threshold($depotB, '5');
        self::assertSame(2, $count());
        $this->get($url)->assertOk()->assertSee('Cahier A4')->assertSee($depotA)->assertSee($depotB);
        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_reports', 'active');
        $this->loginWithPermissions($other, [ModuleLifecycle::permission('afree_reports'), 'reporting.alert.read']);
        $this->get($url)->assertOk()->assertDontSee('Cahier A4');
    }
}
