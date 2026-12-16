<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DeliveryStockFlowTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\DataProvider('partialDeliveryActions')]
    public function test_partial_delivery_keeps_remaining_stock_reserved_and_replay_is_safe(bool $cancel): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');
        $this->setModuleState($org, 'afree_billing', 'active');
        $user = $this->loginWithPermissions($org, [
            ModuleLifecycle::permission('afree_sales'), 'inventory.warehouse.manage',
            'sales.order.read', 'sales.delivery.create', 'sales.order.cancel',
        ]);
        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'raison_sociale' => 'Dorf Super',
            'adresse' => 'Rue de la Recette', 'devise' => 'XAF',
            'fichier_logo_id' => (string) Str::uuid(), 'logo_mime' => 'image/png',
            'logo_encode' => 'iVBORw0KGgoAAAANSUhEUgAAABgAAAAMCAIAAAD3UuoiAAAAIUlEQVR4nGP8//8/AyHAyEhQCQMTYSXEgVGDRg0angYBAGdhAxdjc+YrAAAAAElFTkSuQmCC',
            'cree_le' => now(), 'modifie_le' => now(),
        ]);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $warehouse = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'VENTES', 'name' => 'Entrepôt Ventes', 'is_default' => true,
        ])->assertCreated()->json('data.id');

        // Fixtures d'ouverture ; la réservation et les livraisons utilisent les services réels.
        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product,
            'warehouse_id' => $warehouse, 'physical_qty' => '40.000', 'reserved_qty' => '0.000',
            'product_archived' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $order = (string) Str::uuid();
        $line = (string) Str::uuid();
        $customer = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $customer, 'organization_id' => $org, 'reference' => 'CLI-030',
            'name' => 'Papeterie recette', 'kind' => 'company', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reserve = app(StockReservationGateway::class)->reserve(
            $org, $product, $warehouse, '30', "sales:$order:$line", 'reserve-30', (int) $user->id,
        );
        DB::table('sales_orders')->insert([
            'id' => $order, 'organization_id' => $org, 'number' => 'CMD-030',
            'status' => 'validated', 'customer_id' => $customer, 'customer_name' => 'Papeterie recette',
            'currency' => 'XAF', 'subtotal' => '30000', 'tax_total' => '0', 'total' => '30000',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_order_lines')->insert([
            'id' => $line, 'organization_id' => $org, 'order_id' => $order, 'position' => 1,
            'product_id' => $product, 'sku_snapshot' => 'CAH-030', 'label_snapshot' => 'Cahiers',
            'type_snapshot' => 'stockable', 'unit_snapshot' => 'PC', 'unit_price_snapshot' => '1000',
            'tax_rate_snapshot' => '0', 'quantity' => '30', 'line_subtotal' => '30000',
            'line_tax' => '0', 'line_total' => '30000', 'reservation_reference' => $reserve->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('sales.deliveries.index'))->assertOk()->assertSee('CMD-030')
            ->assertSee(route('sales.deliveries.create', $order), false);
        $this->get(route('sales.deliveries.create', $order))->assertOk()->assertSee('Cahiers');
        $this->get(route('sales.deliveries.create', (string) Str::uuid()))->assertNotFound();

        $events = [];
        Event::listen(OrderDelivered::class, static function (OrderDelivered $event) use (&$events): void {
            $events[] = $event;
        });

        $payload = ['idempotency_key' => 'livraison-1', 'quantities' => [$line => '20']];
        $action = route('sales.deliveries.store', $order);
        $first = $this->post($action, $payload)->assertRedirect();
        $this->post($action, $payload)->assertRedirect($first->headers->get('Location'));
        $this->post($action, ['idempotency_key' => 'livraison-1', 'quantities' => [$line => '21']])
            ->assertSessionHasErrors('quantities');
        $this->assertDatabaseCount('sales_delivery_notes', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $stock = DB::table('inventory_stock_levels')->where('organization_id', $org)->where('product_id', $product)->first();
        self::assertSame(20.0, (float) $stock->physical_qty);
        self::assertSame(10.0, (float) $stock->reserved_qty);
        $this->assertDatabaseHas('sales_orders', ['id' => $order, 'status' => 'partially_delivered']);
        $this->assertDatabaseHas('sales_order_lines', ['id' => $line, 'delivered_quantity' => 20]);
        $this->assertDatabaseHas('sales_delivery_lines', ['quantity' => 20,
            'reservation_reference' => $reserve->id,
            'stock_movement_reference' => DB::table('inventory_movements')->value('id')]);
        self::assertCount(1, $events);
        self::assertFalse($events[0]->complete);
        self::assertSame('20', $events[0]->lines[0]->quantity);
        self::assertSame('XAF', $events[0]->currency);
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertDatabaseHas('billing_invoices', [
            'order_id' => $order, 'delivery_note_id' => $events[0]->deliveryNoteId,
            'total_amount' => 20000, 'status' => 'draft',
        ]);
        $this->assertDatabaseHas('billing_invoice_lines', ['quantity' => 20, 'unit_price' => 1000]);

        $cancelUrl = route('sales.orders.cancel', $order);
        if ($cancel) {
            $this->post($cancelUrl)->assertSessionHasNoErrors();
            $this->post($cancelUrl)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('sales_orders', ['id' => $order, 'status' => 'cancelled']);
            $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 20, 'reserved_qty' => 0]);
            $this->assertDatabaseCount('inventory_movements', 1);
            $this->assertDatabaseCount('billing_invoices', 1);

            return;
        }

        $this->post($action, ['idempotency_key' => 'livraison-2', 'quantities' => [$line => '10']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_orders', ['id' => $order, 'status' => 'delivered']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 10, 'reserved_qty' => 0]);
        self::assertCount(2, $events);
        self::assertTrue($events[1]->complete);
        $this->assertDatabaseCount('billing_invoices', 2);
        $this->assertDatabaseHas('billing_invoices', [
            'order_id' => $order, 'delivery_note_id' => $events[1]->deliveryNoteId,
            'total_amount' => 10000, 'status' => 'draft',
        ]);
        $firstPdf = route('sales.deliveries.pdf', $events[0]->deliveryNoteId);
        $this->get(route('sales.deliveries.show', $events[0]->deliveryNoteId))->assertOk()->assertSee($firstPdf);
        foreach ([20, 10] as $i => $qty) {
            $id = $events[$i]->deliveryNoteId;
            $number = DB::table('sales_delivery_notes')->where('id', $id)->value('delivery_number');
            $content = $this->get(route('sales.deliveries.pdf', $id))->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'attachment; filename="'.$number.'.pdf"')->getContent();
            $this->assertStringStartsWith('%PDF-', $content);
            foreach (['Dorf Super', 'Papeterie recette', 'CMD-030', 'Cahiers', 'Signature du client', '/DeviceGray', '('.$qty.') Tj'] as $text) {
                $this->assertStringContainsString($text, $content);
            }
            $this->assertStringNotContainsString('('.(30 - $qty).') Tj', $content);
            $this->assertStringNotContainsString('(30) Tj', $content);
            $this->assertStringNotContainsString('FCFA', $content);
        }
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('billing_invoices', 2);

        event(new OrderDelivered($org, 'rejeu-facturation', $order, $customer,
            $events[0]->deliveryNoteId, false, 'XAF', $events[0]->lines));
        $this->assertDatabaseCount('billing_invoices', 2);
        $this->post($cancelUrl)->assertSessionHasErrors('commande');
        $this->assertDatabaseHas('sales_orders', ['id' => $order, 'status' => 'delivered']);

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales')]);
        $this->get($firstPdf)->assertForbidden();
        $otherOrg = $this->createOrganization();
        $this->setModuleState($otherOrg, 'afree_sales', 'active');
        $this->loginWithPermissions($otherOrg, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']);
        $this->get($firstPdf)->assertNotFound();
    }

    public static function partialDeliveryActions(): array
    {
        return ['deliver remainder' => [false], 'cancel remainder' => [true]];
    }
}