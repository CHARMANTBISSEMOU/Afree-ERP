<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchaseInventoryReceiptTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    public function test_partial_purchase_receipt_reaches_real_inventory_exactly_once(): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_inventory', 'active');
        $supplier = $this->createSupplier($org);
        $product = $this->createProduct($org);

        $this->actingAsWithPermissions($org, [
            ModuleLifecycle::permission('afree_inventory'), 'inventory.warehouse.manage', 'inventory.stock.read',
        ]);
        $warehouse = (string) $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'MAIN', 'name' => 'Entrepôt principal', 'is_default' => true,
        ])->assertCreated()->json('data.id');

        $stock = app(StockQuery::class);
        $this->assertSame('0.000', $stock->getWarehouseLevel($org, $product, $warehouse)?->physicalQuantity ?? '0.000');

        $this->actingAsWithPermissions($org, [
            'purchase.order.read', 'purchase.order.create', 'purchase.order.submit', 'purchase.receipt.create',
        ]);
        $order = $this->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $supplier,
            'lines' => [['product_id' => $product, 'ordered_qty' => '10', 'negotiated_unit_price' => '1000']],
        ])->assertCreated();

        $url = '/api/v1/purchase/orders/'.$order->json('data.id');
        $this->postJson($url.'/submit')->assertOk()->assertJsonPath('data.status', 'open');

        $payload = [
            'warehouse_id' => $warehouse,
            'idempotency_key' => 'partial-stock-receipt',
            'lines' => [['purchase_order_line_id' => $order->json('data.lines.0.id'), 'quantity' => '4']],
        ];

        $this->setModuleState($org, 'afree_inventory', 'inactive');
        $this->postJson($url.'/receipts', $payload)->assertUnprocessable()
            ->assertJsonPath('code', 'purchase.stock_reception_rejected');
        $this->getJson($url)->assertOk()->assertJsonPath('data.lines.0.remaining_qty', '10.000');
        $this->assertSame('0.000', $stock->getWarehouseLevel($org, $product, $warehouse)?->physicalQuantity ?? '0.000');
        $this->setModuleState($org, 'afree_inventory', 'active');

        $receipt = $this->postJson($url.'/receipts', $payload)->assertCreated()->assertJsonPath('replayed', false);
        $movement = (string) $receipt->json('data.lines.0.stock_movement_reference');
        $this->assertNotSame('', $movement);
        $this->postJson($url.'/receipts', $payload)->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.id', $receipt->json('data.id'))
            ->assertJsonPath('data.lines.0.stock_movement_reference', $movement);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.status', 'partially_received')
            ->assertJsonPath('data.lines.0.received_qty', '4.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '6.000');

        $this->assertSame('4.000', $stock->getWarehouseLevel($org, $product, $warehouse)?->physicalQuantity);
        $this->actingAsWithPermissions($org, [
            ModuleLifecycle::permission('afree_inventory'), 'inventory.stock.read',
        ]);
        $this->getJson('/api/v1/inventory/movements?warehouse_id='.$warehouse)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $movement);

        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.receipt.create']);
        $this->postJson($url.'/receipts', [
            'warehouse_id' => $warehouse,
            'idempotency_key' => 'final-stock-receipt',
            'lines' => [['purchase_order_line_id' => $order->json('data.lines.0.id'), 'quantity' => '6']],
        ])->assertCreated()->assertJsonPath('replayed', false);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.lines.0.received_qty', '10.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '0.000');
        $this->assertSame('10.000', $stock->getWarehouseLevel($org, $product, $warehouse)?->physicalQuantity);
    }
}
