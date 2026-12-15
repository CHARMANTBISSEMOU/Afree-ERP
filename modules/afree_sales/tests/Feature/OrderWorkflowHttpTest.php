<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OrderWorkflowHttpTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_accepted_quote_creates_one_order_and_validates_real_reservations(): void
    {
        [$org, $product, $warehouse] = $this->setupSalesStock();
        $quote = $this->quote($org, $product, ['4', '1'], true);
        $create = route('sales.orders.from-quote', $quote);
        $created = $this->post($create)->assertRedirect()->assertSessionHasNoErrors();
        $id = (string) DB::table('sales_orders')->where('quote_id', $quote)->value('id');
        $created->assertRedirect(route('sales.orders.show', $id));
        $this->post($create)->assertRedirect(route('sales.orders.show', $id));
        $this->assertDatabaseCount('sales_orders', 1);
        $this->assertDatabaseCount('sales_order_lines', 2);
        $this->assertDatabaseHas('sales_orders', ['id' => $id, 'status' => 'draft', 'currency' => 'XAF']);
        $this->assertDatabaseHas('sales_order_lines', ['order_id' => $id, 'sku_snapshot' => 'CAH-01', 'unit_price_snapshot' => 1000]);

        $this->get(route('sales.orders.index'))->assertOk()->assertSee('Client test')
            ->assertSee('Toutes les commandes')->assertSee('so-hero', false);
        $this->get(route('sales.orders.show', $id))->assertOk()->assertSee('Valider et réserver')
            ->assertSee('so-summary', false)->assertSee('Articles commandés');
        $validate = route('sales.orders.validate', $id);
        $this->post($validate)->assertRedirect(route('sales.orders.show', $id))->assertSessionHasNoErrors();
        $this->post($validate)->assertRedirect(route('sales.orders.show', $id))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_orders', ['id' => $id, 'status' => 'validated']);
        $this->assertDatabaseCount('inventory_reservations', 1);
        $ref = DB::table('inventory_reservations')->where('organization_id', $org)->value('id');
        $this->assertDatabaseHas('sales_order_lines', ['order_id' => $id, 'type_snapshot' => 'stockable', 'reservation_reference' => $ref]);
        $this->assertDatabaseHas('sales_order_lines', ['order_id' => $id, 'type_snapshot' => 'service', 'reservation_reference' => null]);
        $this->assertDatabaseHas('inventory_stock_levels', ['warehouse_id' => $warehouse, 'physical_qty' => 10, 'reserved_qty' => 4]);
        $this->get(route('sales.orders.show', $id))->assertOk()->assertSee('Préparer la livraison');
    }

    public function test_insufficient_stock_on_second_line_rolls_back_reservation_and_keeps_draft(): void
    {
        [$org, $product, $warehouse] = $this->setupSalesStock();
        $quote = $this->quote($org, $product, ['6', '6']);
        $this->post(route('sales.orders.from-quote', $quote))->assertRedirect()->assertSessionHasNoErrors();
        $id = (string) DB::table('sales_orders')->where('quote_id', $quote)->value('id');

        $this->post(route('sales.orders.validate', $id))->assertRedirect(route('sales.orders.show', $id))
            ->assertSessionHasErrors('commande');
        $this->assertDatabaseHas('sales_orders', ['id' => $id, 'status' => 'draft']);
        self::assertSame(0, DB::table('sales_order_lines')->where('order_id', $id)->whereNotNull('reservation_reference')->count());
        $this->assertDatabaseCount('inventory_reservations', 0);
        $this->assertDatabaseHas('inventory_stock_levels', ['warehouse_id' => $warehouse, 'physical_qty' => 10, 'reserved_qty' => 0]);
    }

    public function test_wrong_right_or_organization_cannot_convert_quote_and_draft_cannot_be_converted(): void
    {
        [$org, $product] = $this->setupSalesStock();
        $draft = $this->quote($org, $product, ['1'], status: 'draft');
        $this->post(route('sales.orders.from-quote', $draft))->assertSessionHasErrors('commande');

        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_sales', 'active');
        $this->loginWithPermissions($other, [
            ModuleLifecycle::permission('afree_sales'), 'sales.order.read', 'sales.order.create', 'sales.quote.read',
        ]);
        $this->post(route('sales.orders.from-quote', $draft))->assertNotFound();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']);
        $this->post(route('sales.orders.from-quote', $draft))->assertForbidden();
        $this->assertDatabaseCount('sales_orders', 0);
    }

    public function test_cancelling_releases_real_reservations_once_and_preserves_physical_stock(): void
    {
        [$org, $product, $warehouse] = $this->setupSalesStock();
        $quote = $this->quote($org, $product, ['4']);
        $this->post(route('sales.orders.from-quote', $quote))->assertRedirect();
        $id = (string) DB::table('sales_orders')->where('quote_id', $quote)->value('id');
        $this->post(route('sales.orders.validate', $id))->assertSessionHasNoErrors();
        $url = route('sales.orders.cancel', $id);
        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_sales', 'active');
        $this->loginWithPermissions($other, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read', 'sales.order.cancel']);
        $this->post($url)->assertNotFound();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']);
        $this->post($url)->assertForbidden();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read', 'sales.order.cancel']);
        $this->post($url, ['reason' => 'Commande client annulée'])->assertSessionHasNoErrors();
        $this->postJson('/api/v1/sales/orders/'.$id.'/cancel', ['reason' => 'Nouveau motif'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('sales_orders', ['id' => $id, 'status' => 'cancelled', 'cancel_reason' => 'Commande client annulée']);
        $this->assertDatabaseHas('inventory_stock_levels', ['warehouse_id' => $warehouse, 'physical_qty' => 10, 'reserved_qty' => 0]);
        $this->assertDatabaseHas('inventory_reservations', ['organization_id' => $org, 'status' => 'released']);
    }

    private function setupSalesStock(): array
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->loginWithPermissions($org, [
            ModuleLifecycle::permission('afree_sales'), 'inventory.warehouse.manage',
            'sales.order.read', 'sales.order.create', 'sales.quote.read', 'sales.order.validate', 'sales.delivery.create',
        ]);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $warehouse = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'COMMANDES', 'name' => 'Entrepôt commandes', 'is_default' => true,
        ])->assertCreated()->json('data.id');
        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product,
            'warehouse_id' => $warehouse, 'physical_qty' => '10.000', 'reserved_qty' => '0.000',
            'product_archived' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$org, $product, $warehouse];
    }

    private function quote(string $org, string $product, array $quantities, bool $lastIsService = false, string $status = 'accepted'): string
    {
        $id = (string) Str::uuid();
        $sum = array_sum($quantities) * 1000;
        DB::table('sales_quotes')->insert([
            'id' => $id, 'organization_id' => $org, 'number' => 'DEV-'.Str::random(8),
            'customer_id' => (string) Str::uuid(), 'customer_name' => 'Client test',
            'issued_on' => today()->toDateString(), 'valid_until' => today()->addMonth()->toDateString(),
            'status' => $status, 'currency' => 'XAF', 'subtotal' => $sum, 'tax_total' => 0, 'total' => $sum,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($quantities as $i => $quantity) {
            $service = $lastIsService && $i === count($quantities) - 1;
            DB::table('sales_quote_lines')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $org, 'quote_id' => $id,
                'product_id' => $service ? (string) Str::uuid() : $product, 'position' => $i + 1,
                'sku_snapshot' => $service ? 'SERV-01' : 'CAH-01', 'label_snapshot' => $service ? 'Saisie' : 'Cahier',
                'type_snapshot' => $service ? 'service' : 'stockable', 'unit_snapshot' => 'PC',
                'unit_price_snapshot' => 1000, 'tax_rate_snapshot' => 0, 'quantity' => $quantity,
                'line_subtotal' => $quantity * 1000, 'line_tax' => 0, 'line_total' => $quantity * 1000,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }
}
