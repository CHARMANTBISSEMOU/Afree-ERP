<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FirstProductStockJourneyTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    public function test_first_product_guides_through_warehouse_then_confirms_only_one_entry(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create', 'inventory.warehouse.manage']);

        $this->get(route('catalog.products.create'))->assertOk()->assertSee('Ajouter une unité');
        $unit = $this->createCatalogUnit('SAC', 'Sac');
        $show = $this->post(route('catalog.products.store'), [
            'type' => 'stockable', 'name' => 'Riz 5 kg', 'sku' => 'RIZ-GUIDE', 'unit_id' => $unit,
        ])->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');
        $product = (string) DB::table('catalog_products')->where('sku', 'RIZ-GUIDE')->value('id');
        $receipt = route('inventory.movements.receipt.create', ['initial_product' => $product]);
        $warehouseForm = route('inventory.warehouses.create', ['initial_product' => $product]);
        $this->get($show)->assertOk()->assertSee('Produit enregistré')->assertSee('Enregistrer le stock initial')->assertSee($receipt);
        $this->get($show)->assertOk()->assertDontSee('Enregistrer le stock initial');
        $this->get($receipt)->assertOk()->assertSee('Riz 5 kg')->assertSee('Créez d’abord un entrepôt')->assertSee($warehouseForm);
        $this->get($warehouseForm)->assertOk()->assertSee('Riz 5 kg')->assertSee($receipt);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('inventory.warehouses.store'), [
            'name' => 'Dépôt Dorf Super', 'code' => 'DORF', 'status' => 'active', 'initial_product' => $product,
        ])->assertRedirect($receipt)->assertSessionHasNoErrors();
        $warehouse = (string) DB::table('inventory_warehouses')->where('code', 'DORF')->value('id');
        $form = $this->get($receipt)->assertOk()->assertSee('Quantité présente')->assertSee('Confirmer le stock initial')
            ->assertViewHas('initialProduct', fn ($item) => $item->id === $product);
        $stock = route('inventory.stock.index', ['warehouse_id' => $warehouse, 'product' => $product]);
        $payload = [
            'product_id' => $product, 'initial_product' => $product, 'warehouse_id' => $warehouse,
            'quantity' => '12', 'reason' => 'Stock initial', 'idempotency_key' => $form->viewData('idempotencyKey'),
        ];
        $store = route('inventory.movements.receipt.store');
        $this->from($receipt)->post($store, array_replace($payload, ['quantity' => '0']))
            ->assertRedirect($receipt)->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->post($store, $payload)->assertRedirect($stock);
        $this->post($store, $payload)->assertRedirect($stock)
            ->assertSessionHas('inventory_notice', "Cette entrée était déjà enregistrée : rien n'a été ajouté une deuxième fois.");
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'warehouse_id' => $warehouse, 'physical_qty' => 12,
        ]);
        $this->get($stock)->assertOk()->assertSee('Riz 5 kg');
    }

    public function test_guide_respects_access_organization_and_product_type(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $unit = $this->createCatalogUnit();
        $show = $this->post(route('catalog.products.store'), [
            'name' => 'Réserve', 'type' => 'stockable', 'sku' => 'RESERVE-GUIDE', 'unit_id' => $unit,
        ])->assertRedirect()->headers->get('Location');
        $this->get($show)->assertOk()->assertDontSee('Enregistrer le stock initial');
        $product = (string) DB::table('catalog_products')->where('sku', 'RESERVE-GUIDE')->value('id');
        $form = fn (string $id) => route('inventory.movements.receipt.create', ['initial_product' => $id]);
        $this->get($form($product))->assertForbidden();

        $foreign = $this->createOrganization();
        $this->loginWithPermissions($foreign, ['inventory.stock.read', 'inventory.movement.create', 'inventory.warehouse.manage']);
        $this->get($form($product))->assertNotFound();
        $this->get($form('not-an-id'))->assertNotFound();
        $this->post(route('inventory.warehouses.store'), [
            'name' => 'Entrepôt externe', 'code' => 'EXT', 'initial_product' => $product,
        ])->assertNotFound();
        $this->assertDatabaseCount('inventory_warehouses', 0);

        $unit = $this->createCatalogUnit();
        $show = $this->post(route('catalog.products.store'), [
            'name' => 'Livraison', 'type' => 'service', 'sku' => 'SERVICE-GUIDE', 'unit_id' => $unit,
        ])->assertRedirect()->headers->get('Location');
        $this->get($show)->assertOk()->assertSee('Un service n’a pas de stock à renseigner')->assertDontSee('Enregistrer le stock initial');
        $service = (string) DB::table('catalog_products')->where('sku', 'SERVICE-GUIDE')->value('id');
        $this->get($form($service))->assertNotFound();
        $this->post(route('inventory.movements.receipt.store'), [
            'product_id' => $service, 'initial_product' => $product, 'warehouse_id' => Str::uuid()->toString(),
            'quantity' => '12', 'reason' => 'Stock initial', 'idempotency_key' => Str::uuid()->toString(),
        ])->assertSessionHasErrors('initial_product');
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
