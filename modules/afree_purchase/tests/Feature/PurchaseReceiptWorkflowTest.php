<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Purchase\Tests\Doubles\FakeStockReceiver;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PurchaseReceiptWorkflowTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/purchase/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
        $this->app->setLocale('fr');
    }

    /** @return array{org: string, orderId: string, lineId: string, warehouseId: string, receiver: FakeStockReceiver} */
    private function prepareOpenOrder(string $qty = '10'): array
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'REC-ITEM', '1000');
        $warehouseId = (string) Str::uuid();
        $receiver = $this->bindFakeStockReceiver();

        $this->actingAsWithPermissions($org, [
            'purchase.order.read',
            'purchase.order.create',
            'purchase.order.submit',
            'purchase.receipt.create',
        ]);

        $created = $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => $qty, 'negotiated_unit_price' => '1000']],
        ])->assertCreated();

        $orderId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.lines.0.id');

        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'open');

        return compact('org', 'orderId', 'lineId', 'warehouseId', 'receiver');
    }

    public function test_partial_then_complete_receipts_update_remaining_qty_and_status(): void
    {
        ['orderId' => $orderId, 'lineId' => $lineId, 'warehouseId' => $warehouseId, 'receiver' => $receiver] = $this->prepareOpenOrder('10');

        // Réception partielle : 4 sur 10.
        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'rec-part-1',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '4']],
        ])
            ->assertCreated()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('data.lines.0.quantity', '4.000');

        $this->getJson(self::API."orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'partially_received')
            ->assertJsonPath('data.lines.0.received_qty', '4.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '6.000');

        // Réception finale : 6 sur 6 restants.
        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'rec-part-2',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '6']],
        ])
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->getJson(self::API."orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.lines.0.received_qty', '10.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '0.000');

        $this->assertCount(2, $receiver->calls);
    }

    public function test_idempotency_replay_returns_existing_receipt_without_calling_stock_receiver_twice(): void
    {
        ['orderId' => $orderId, 'lineId' => $lineId, 'warehouseId' => $warehouseId, 'receiver' => $receiver] = $this->prepareOpenOrder('10');

        $payload = [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'idem-key-123',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '3']],
        ];

        $first = $this->postJson(self::API."orders/{$orderId}/receipts", $payload)
            ->assertCreated()
            ->assertJsonPath('replayed', false);
        $receiptId = $first->json('data.id');

        // Rejeu strictement identique : 200 replayed=true, StockReceiver appelé une seule fois.
        $this->postJson(self::API."orders/{$orderId}/receipts", $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.id', $receiptId);

        $this->assertCount(1, $receiver->calls);
        $this->getJson(self::API."orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.lines.0.received_qty', '3.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '7.000');

        // Même clé d'idempotence avec une autre quantité : conflit 409.
        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'idem-key-123',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '5']],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'purchase.idempotency_conflict');
    }

    public function test_stock_receiver_refusal_rolls_back_receipt_and_quantities(): void
    {
        ['orderId' => $orderId, 'lineId' => $lineId, 'warehouseId' => $warehouseId, 'receiver' => $receiver] = $this->prepareOpenOrder('10');

        $receiver->rejectNext('inventory.warehouse_inactive', 'Entrepôt inactif côté Stocks');

        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'rec-rollback-1',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '5']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'purchase.stock_reception_rejected');

        $this->assertSame(0, DB::table('purchase_receipts')->count());
        $this->assertSame(0, DB::table('purchase_receipt_lines')->count());

        $this->getJson(self::API."orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.lines.0.received_qty', '0.000')
            ->assertJsonPath('data.lines.0.remaining_qty', '10.000');
    }

    public function test_exceeding_remaining_quantity_is_rejected_without_calling_stock_receiver(): void
    {
        ['orderId' => $orderId, 'lineId' => $lineId, 'warehouseId' => $warehouseId, 'receiver' => $receiver] = $this->prepareOpenOrder('5');

        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'rec-over-1',
            'lines' => [['purchase_order_line_id' => $lineId, 'quantity' => '6']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'purchase.quantity_exceeds_remaining');

        $this->assertCount(0, $receiver->calls);
        $this->assertSame(0, DB::table('purchase_receipts')->count());
    }

    public function test_referencing_order_line_from_another_organization_is_rejected(): void
    {
        ['orderId' => $orderIdA, 'warehouseId' => $warehouseId] = $this->prepareOpenOrder('5');

        $orgB = $this->createOrganization();
        $supplierB = $this->createSupplier($orgB, 'Fournisseur B');
        $productB = $this->createProduct($orgB, 'REC-B', '1000');

        $this->actingAsWithPermissions($orgB, [
            'purchase.order.create',
            'purchase.order.submit',
            'purchase.receipt.create',
        ]);
        $createdB = $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierB,
            'lines' => [['product_id' => $productB, 'ordered_qty' => '5', 'negotiated_unit_price' => '1000']],
        ])->assertCreated();
        $lineIdB = (string) $createdB->json('data.lines.0.id');

        // Utilisateur Org A tente de réceptionner la commande d'Org A en injectant une ligne d'Org B.
        $this->actingAsWithPermissions($this->orderOrg($orderIdA), ['purchase.receipt.create']);
        $this->postJson(self::API."orders/{$orderIdA}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'rec-foreign-line',
            'lines' => [['purchase_order_line_id' => $lineIdB, 'quantity' => '1']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'purchase.order_line_not_found');
    }

    private function orderOrg(string $orderId): string
    {
        return (string) DB::table('purchase_orders')->where('id', $orderId)->value('organization_id');
    }
}
