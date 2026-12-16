<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tableau de bord, images produits et liens vers le Catalogue (sans toucher au code du Catalogue). */
final class StockDashboardTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    private const WEB = '/espace/afree_inventory/';

    public function test_dashboard_sums_quantities_by_type_and_values_each_warehouse_in_fcfa(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $unit = $this->createCatalogUnit();
        $cahier = $this->createCatalogProduct($unit, ['sku' => 'CAH-1', 'name' => 'Cahier', 'standard_price' => '1000']);
        $stylo = $this->createCatalogProduct($unit, ['sku' => 'STY-1', 'name' => 'Stylo', 'type' => 'consumable', 'standard_price' => '250']);
        $a = $this->warehouse($org, 'A');
        $b = $this->warehouse($org, 'B');

        $this->post(self::WEB.'entrees', $this->form($cahier, $a, '10'))->assertRedirect();
        $this->post(self::WEB.'entrees', $this->form($cahier, $b, '5'))->assertRedirect();
        $this->post(self::WEB.'entrees', $this->form($stylo, $a, '4'))->assertRedirect();

        $data = $this->getJson('/api/v1/inventory/dashboard')->assertOk()->json('data');

        // Valeur = quantité × prix HT du Catalogue : A = 10×1000 + 4×250 = 11 000 ; B = 5×1000 = 5 000.
        $this->assertSame('XAF', $data['currency']);
        $this->assertSame(1600000, $data['totals']['value_cents']);
        $this->assertSame(2, $data['totals']['products']);
        $this->assertSame(2, $data['totals']['warehouses']);

        $warehouses = array_column($data['by_warehouse'], null, 'code');
        $this->assertSame(1100000, $warehouses['A']['value_cents']);
        $this->assertSame(500000, $warehouses['B']['value_cents']);
        $this->assertSame(69, $warehouses['A']['share_percent']);

        $types = array_column($data['by_type'], null, 'type');
        $this->assertSame('15', $types['stockable']['physical_display']);
        $this->assertSame('4', $types['consumable']['physical_display']);
        $this->assertSame(1500000, $types['stockable']['value_cents']);
        $this->assertSame('CAH-1', $data['top_products'][0]['sku']);

        $this->get(self::WEB.'tableau-de-bord')->assertOk()
            ->assertSee('Tableau de bord du stock')
            ->assertSee("16\u{202F}000 FCFA")
            ->assertSee("11\u{202F}000 FCFA")
            ->assertSee('Consommable')
            ->assertSee('/espace/afree_catalog/produits/'.$cahier.'/image', false);
    }

    public function test_dashboard_requires_stock_read_permission_and_is_empty_without_stock(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->get(self::WEB.'tableau-de-bord')->assertOk()->assertSee('Aucun stock pour l’instant', false);

        $other = $this->createOrganization();
        $this->loginWithPermissions($other, ['inventory.movement.create']);
        $this->get(self::WEB.'tableau-de-bord')->assertForbidden();
        $this->getJson('/api/v1/inventory/dashboard')->assertForbidden();
    }

    public function test_stock_list_shows_the_catalog_image(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $this->post(self::WEB.'entrees', $this->form($product, $this->warehouse($org, 'A'), '3'))->assertRedirect();

        $this->get(self::WEB.'niveaux')->assertOk()
            ->assertSee('class="inventory-thumb"', false)
            ->assertSee('/espace/afree_catalog/produits/'.$product.'/image', false);
    }

    public function test_receipt_form_finds_a_product_by_sku_or_barcode_through_the_catalog(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $unit = $this->createCatalogUnit();
        $product = $this->createCatalogProduct($unit, ['sku' => 'CAH-77', 'name' => 'Cahier 200 pages', 'barcode' => '6001234567890']);
        $this->createCatalogProduct($unit, ['sku' => 'SRV-1', 'name' => 'Livraison', 'type' => 'service']);
        $this->warehouse($org, 'A');

        $this->get(self::WEB.'entrees/nouvelle?code=CAH-77')->assertOk()
            ->assertSee('Article trouvé dans le Catalogue')
            ->assertSee('value="'.$product.'" selected', false);

        $this->get(self::WEB.'sorties/nouvelle?code=6001234567890')->assertOk()
            ->assertSee('Article trouvé dans le Catalogue');

        $this->get(self::WEB.'entrees/nouvelle?code=SRV-1')->assertOk()
            ->assertSee('n’est pas un article stockable', false);

        // Code inconnu : on propose de créer l'article dans le Catalogue (l'utilisateur a catalog.product.create).
        $this->get(self::WEB.'entrees/nouvelle?code=INCONNU-9')->assertOk()
            ->assertSee('Aucun article actif ne porte le code', false)
            ->assertSee('Créer l’article dans le Catalogue', false)
            ->assertSee('/espace/afree_catalog/nouveau-produit', false);
    }

    public function test_catalog_create_link_is_hidden_without_catalog_create_permission(): void
    {
        $org = $this->createOrganization();
        // Compte qui gère les stocks mais n'a pas le droit de créer des articles.
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create'], includeCatalog: false);
        $this->warehouse($org, 'A');

        $this->get(self::WEB.'entrees/nouvelle?code=INCONNU-9')->assertOk()
            ->assertSee('Aucun article actif ne porte le code', false)
            ->assertSee('catalog.product.create')
            ->assertDontSee('/espace/afree_catalog/nouveau-produit', false);
        $this->get(self::WEB.'tableau-de-bord')->assertOk()
            ->assertDontSee('/espace/afree_catalog/nouveau-produit', false);
    }

    private function warehouse(string $org, string $code): string
    {
        $id = (string) Str::uuid();
        DB::table('inventory_warehouses')->insert([
            'id' => $id, 'organization_id' => $org, 'code' => $code, 'name' => 'Magasin '.$code, 'status' => 'active',
        ]);

        return $id;
    }

    /** @return array<string, string> */
    private function form(string $product, string $warehouse, string $quantity): array
    {
        return [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => $quantity,
            'reason' => 'Test',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
