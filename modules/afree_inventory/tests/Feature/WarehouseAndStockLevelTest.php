<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Services\ExpectedStockProvider;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WarehouseAndStockLevelTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private const WEB = '/espace/afree_inventory/';
    private const API = '/api/v1/inventory/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_module_and_catalog_activation_and_permissions_are_enforced(): void
    {
        $org = $this->createOrganization(activateCatalog: false, activateInventory: true);
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        // Catalogue manquant => refus 404 sur les écrans et API Stocks
        $this->get(self::WEB.'niveaux')->assertNotFound();
        $this->getJson(self::API.'warehouses')->assertNotFound();

        // Activation de Catalogue mais désactivation de Stocks => 404
        $this->setModuleState($org, 'afree_catalog', 'active');
        $this->setModuleState($org, 'afree_inventory', 'installed');
        $this->get(self::WEB.'niveaux')->assertNotFound();
        $this->getJson(self::API.'stock')->assertNotFound();

        // Activation des deux mais sans droits métier => 403
        $this->setModuleState($org, 'afree_inventory', 'active');
        $this->loginWithPermissions($org, []);
        $this->get(self::WEB.'niveaux')->assertForbidden();
        $this->get(self::WEB.'entrepots')->assertForbidden();
        $this->getJson(self::API.'stock')->assertForbidden();
        $this->postJson(self::API.'warehouses', ['code' => 'MAIN', 'name' => 'Principal'])->assertForbidden();

        // Lecteur seul : peut consulter niveaux et entrepôts mais ne peut pas écrire
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->get(self::WEB.'niveaux')->assertOk();
        $this->get(self::WEB.'entrepots')->assertOk();
        $this->get(self::WEB.'entrepots/nouveau')->assertForbidden();
        $this->postJson(self::API.'warehouses', ['code' => 'MAIN', 'name' => 'Principal'])->assertForbidden();
    }

    public function test_warehouse_crud_default_rule_and_tenant_isolation(): void
    {
        $orgA = $this->createOrganization();
        $this->loginWithPermissions($orgA, ['inventory.stock.read', 'inventory.warehouse.manage']);

        // Impossible de forger organization_id depuis le formulaire ou l'API
        $this->postJson(self::API.'warehouses', [
            'organization_id' => (string) Str::uuid(),
            'code' => 'main',
            'name' => 'Entrepôt Central',
        ])->assertUnprocessable()->assertJsonValidationErrors('organization_id');

        // Création d'un entrepôt actif par défaut
        $wh1 = $this->postJson(self::API.'warehouses', [
            'code' => ' main ',
            'name' => 'Entrepôt Central',
            'location' => 'Douala - Akwa',
            'status' => 'active',
            'is_default' => true,
            'selection_priority' => 10,
            'selection_notes' => 'Prioritaire comptoir',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'MAIN')
            ->assertJsonPath('data.is_default', true)
            ->json('data.id');

        // Création d'un deuxième entrepôt inactif : ne peut pas être par défaut
        $this->postJson(self::API.'warehouses', [
            'code' => 'sec',
            'name' => 'Entrepôt Secondaire',
            'status' => 'inactive',
            'is_default' => true,
        ])->assertUnprocessable();

        $wh2 = $this->postJson(self::API.'warehouses', [
            'code' => 'sec',
            'name' => 'Entrepôt Secondaire',
            'status' => 'active',
            'is_default' => false,
            'selection_priority' => 20,
        ])->assertCreated()->json('data.id');

        // Promotion de wh2 par défaut : wh1 perd automatiquement is_default
        $this->postJson(self::API.'warehouses/'.$wh2.'/default')
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse((bool) DB::table('inventory_warehouses')->where('id', $wh1)->value('is_default'));
        $this->assertTrue((bool) DB::table('inventory_warehouses')->where('id', $wh2)->value('is_default'));

        // Écrans web
        $this->get(self::WEB.'entrepots')
            ->assertOk()
            ->assertSee('Entrepôt Central')
            ->assertSee('Entrepôt Secondaire')
            ->assertSee('Par défaut');

        $this->get(self::WEB.'entrepots/'.$wh2)
            ->assertOk()
            ->assertSee('SEC')
            ->assertSee('Oui');

        // Isolation inter-entreprises
        $orgB = $this->createOrganization();
        $this->loginWithPermissions($orgB, ['inventory.stock.read', 'inventory.warehouse.manage']);
        $this->getJson(self::API.'warehouses/'.$wh1)->assertNotFound();
        $this->patchJson(self::API.'warehouses/'.$wh1, ['name' => 'Pirate'])->assertNotFound();
        $this->get(self::WEB.'entrepots/'.$wh1)->assertNotFound();
        $this->get(self::WEB.'entrepots')->assertOk()->assertDontSee('Entrepôt Central');
    }

    public function test_stock_levels_display_catalog_data_expected_fallback_and_alert_thresholds(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $unitPc = $this->createCatalogUnit('PC', 'Pièce');
        $unitKg = $this->createCatalogUnit('KG', 'Kilogramme');
        $notebookId = $this->createCatalogProduct($unitPc, ['sku' => 'CAH-01', 'name' => 'Cahier 200 pages', 'type' => 'stockable']);
        $sugarId = $this->createCatalogProduct($unitKg, ['sku' => 'SUC-01', 'name' => 'Papier en vrac', 'type' => 'consumable']);
        $serviceId = $this->createCatalogProduct($unitPc, ['sku' => 'SRV-01', 'name' => 'Livraison', 'type' => 'service']);

        $whId = $this->postJson(self::API.'warehouses', [
            'code' => 'DEPOT-1',
            'name' => 'Dépôt Principal',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        // Un service est refusé pour les opérations de stock
        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $serviceId,
            'warehouse_id' => $whId,
            'alert_threshold' => '2',
        ])->assertUnprocessable()->assertJsonPath('code', 'inventory.product_not_stockable');

        // Précision invalide pour l'unité PC (entière) refusée
        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $notebookId,
            'warehouse_id' => $whId,
            'alert_threshold' => '2.5',
        ])->assertUnprocessable()->assertJsonPath('code', 'inventory.invalid_quantity');

        // Rollback annule StockLevelLow
        $lowEvents = [];
        Event::listen(StockLevelLow::class, function (StockLevelLow $event) use (&$lowEvents): void {
            $lowEvents[] = $event;
        });

        DB::beginTransaction();
        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $notebookId,
            'warehouse_id' => $whId,
            'alert_threshold' => '5',
        ])->assertOk()
            ->assertJsonPath('available_quantity', '0.000')
            ->assertJsonPath('alert_threshold', '5.000')
            ->assertJsonPath('low_stock', true)
            ->assertJsonPath('expected_quantity', null);
        $this->assertSame([], $lowEvents);
        DB::rollBack();
        $this->assertSame([], $lowEvents);

        // Enregistrement réel après commit + unité mesurable acceptant les décimales
        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $notebookId,
            'warehouse_id' => $whId,
            'alert_threshold' => '5',
        ])->assertOk();
        $this->assertCount(1, $lowEvents);

        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $sugarId,
            'warehouse_id' => $whId,
            'alert_threshold' => '2.500',
        ])->assertOk()->assertJsonPath('alert_threshold', '2.500');

        // Simuler des quantités physiques/réservées en base pour vérifier disponible = physique - réservée
        DB::table('inventory_stock_levels')
            ->where('organization_id', $org)
            ->where('product_id', $notebookId)
            ->update(['physical_qty' => '10.000', 'reserved_qty' => '4.000']);

        // Écran web : affiche SKU, nom, physique, réservée, disponible, "non renseignée" pour attendue
        $this->get(self::WEB.'niveaux')
            ->assertOk()
            ->assertSee('CAH-01')
            ->assertSee('Cahier 200 pages')
            ->assertSee('Dépôt Principal')
            ->assertSee('non renseignée')
            ->assertSee('Stock bas'); // sugarId est à 0 <= 2.500

        // API stock?product=...
        $this->getJson(self::API.'stock?product='.$notebookId)
            ->assertOk()
            ->assertJsonPath('summary.sku', 'CAH-01')
            ->assertJsonPath('summary.total_physical', '10.000')
            ->assertJsonPath('summary.total_reserved', '4.000')
            ->assertJsonPath('summary.total_available', '6.000')
            ->assertJsonPath('summary.total_expected', null)
            ->assertJsonPath('summary.low_stock', false);
    }

    public function test_expected_stock_provider_is_shown_separately_from_available_stock(): void
    {
        $this->app->instance(ExpectedStockProvider::class, new class implements ExpectedStockProvider
        {
            public function expectedQuantitiesByProduct(string $organizationId, array $productIds, ?string $warehouseId = null): array
            {
                $out = [];
                foreach ($productIds as $id) {
                    $out[$id] = '12.000';
                }

                return $out;
            }
        });

        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $unitPc = $this->createCatalogUnit('PC', 'Pièce');
        $notebookId = $this->createCatalogProduct($unitPc, ['sku' => 'CAH-EXP', 'name' => 'Cahier attendu']);
        $whId = $this->postJson(self::API.'warehouses', [
            'code' => 'DEPOT-EXP',
            'name' => 'Dépôt Attendu',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $this->putJson(self::API.'stock/threshold', [
            'product_id' => $notebookId,
            'warehouse_id' => $whId,
            'alert_threshold' => '2',
        ])->assertOk();

        DB::table('inventory_stock_levels')
            ->where('organization_id', $org)
            ->where('product_id', $notebookId)
            ->update(['physical_qty' => '10.000', 'reserved_qty' => '4.000']);

        $this->getJson(self::API.'stock?product='.$notebookId)
            ->assertOk()
            ->assertJsonPath('summary.total_available', '6.000')
            ->assertJsonPath('summary.total_expected', '12.000');

        $this->get(self::WEB.'niveaux')
            ->assertOk()
            ->assertSee('CAH-EXP')
            ->assertSee('12');
    }

    public function test_web_forms_filters_threshold_clearing_and_permissions_command(): void
    {
        $org = $this->createOrganization();
        DB::table('base_roles')->insertOrIgnore(['code' => 'stock-manager']);
        $this->artisan('inventory:permissions', [
            '--role' => 'stock-manager',
            '--grant' => ['inventory.stock.read', 'inventory.warehouse.manage'],
        ])->assertSuccessful();

        foreach ([
            'inventory.stock.read',
            'inventory.movement.create',
            'inventory.reservation.manage',
            'inventory.adjustment.create',
            'inventory.adjustment.validate',
            'inventory.warehouse.manage',
        ] as $code) {
            $this->assertDatabaseHas('base_permissions', ['code' => $code]);
        }

        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.warehouse.manage']);

        $this->get('/espace/afree_inventory')->assertRedirect(self::WEB.'niveaux');
        $this->get(self::WEB.'entrepots/nouveau')->assertOk();

        $this->post(self::WEB.'entrepots', [
            'code' => 'WEB-01',
            'name' => 'Entrepôt Web',
            'location' => 'Yaoundé',
            'status' => 'active',
            'is_default' => '1',
            'selection_priority' => '5',
        ])->assertRedirect();

        $whId = (string) DB::table('inventory_warehouses')->where('organization_id', $org)->where('code', 'WEB-01')->value('id');
        $this->get(self::WEB.'entrepots/'.$whId.'/modifier')->assertOk()->assertSee('WEB-01');

        // PATCH sans is_default décoche la case et met à jour le nom
        $this->patch(self::WEB.'entrepots/'.$whId, [
            'code' => 'WEB-01',
            'name' => 'Entrepôt Web Modifié',
            'status' => 'active',
            'selection_priority' => '15',
        ])->assertRedirect(self::WEB.'entrepots/'.$whId);

        $this->assertDatabaseHas('inventory_warehouses', [
            'id' => $whId,
            'name' => 'Entrepôt Web Modifié',
            'is_default' => 0,
            'selection_priority' => 15,
        ]);

        $unitId = $this->createCatalogUnit('PC', 'Pièce');
        $prodId = $this->createCatalogProduct($unitId, ['sku' => 'FIL-01', 'name' => 'Article Filtré']);

        $this->post(self::WEB.'niveaux/seuil', [
            'product_id' => $prodId,
            'warehouse_id' => $whId,
            'alert_threshold' => '4',
        ])->assertRedirect(self::WEB.'niveaux');

        $this->get(self::WEB.'niveaux?q=FIL-01&warehouse_id='.$whId.'&low_stock=1&sort=available_asc')
            ->assertOk()
            ->assertSee('Article Filtré')
            ->assertSee('Stock bas');

        // Retirer le seuil (chaîne vide => null)
        $this->post(self::WEB.'niveaux/seuil', [
            'product_id' => $prodId,
            'warehouse_id' => $whId,
            'alert_threshold' => '',
        ])->assertRedirect(self::WEB.'niveaux');

        $this->assertNull(
            DB::table('inventory_stock_levels')
                ->where('organization_id', $org)
                ->where('product_id', $prodId)
                ->where('warehouse_id', $whId)
                ->value('alert_threshold')
        );

        $this->getJson(self::API.'stock?product=not-a-uuid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product');
    }
}
