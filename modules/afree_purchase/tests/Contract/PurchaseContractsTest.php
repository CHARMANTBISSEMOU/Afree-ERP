<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Contract;

use Afree\Purchase\Application\Ports\StockReceiptLineRequest;
use Afree\Purchase\Application\Ports\StockReceiptRequest;
use Afree\Purchase\Application\Ports\StockReceptionRejectedException;
use Afree\Purchase\Application\PurchaseOrderService;
use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;
use Afree\Purchase\Contracts\Services\PurchaseOrderQuery;
use Afree\Purchase\Tests\Doubles\FakeStockReceiver;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PurchaseContractsTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_purchase_order_query_returns_dto_and_isolates_organizations(): void
    {
        $orgA = $this->createOrganization();
        $orgB = $this->createOrganization();
        $supplierId = $this->createSupplier($orgA);
        $productId = $this->createProduct($orgA, 'SKU-CON-1', '2500');
        $creator = $this->createUserWithPermissions($orgA, ['purchase.order.create']);

        $deliveryDate = now()->addDays(4)->toDateString();
        $order = app(PurchaseOrderService::class)->create(
            $orgA,
            $supplierId,
            'XAF',
            [['product_id' => $productId, 'ordered_qty' => '4', 'negotiated_unit_price' => '2500', 'tax_rate' => '0']],
            (int) $creator->id,
            $deliveryDate
        );

        $query = app(PurchaseOrderQuery::class);
        $summary = $query->findById($orgA, $order->id);

        $this->assertInstanceOf(PurchaseOrderSummary::class, $summary);
        $this->assertSame($order->reference, $summary->reference);
        $this->assertSame('10000.00', $summary->totalInclTax);
        $this->assertCount(1, $summary->lines);
        $this->assertSame('SKU-CON-1', $summary->lines[0]->productSku);
        $this->assertSame($deliveryDate, $summary->expectedDeliveryDate);

        $this->assertNull($query->findById($orgB, $order->id));
    }

    public function test_stock_receiver_port_contract_supports_acceptance_and_rejection(): void
    {
        $receiver = new FakeStockReceiver;
        $request = new StockReceiptRequest(
            purchaseOrderId: (string) Str::uuid(),
            purchaseOrderReference: 'PO-2026-0001',
            receiptReference: 'REC-2026-0001',
            warehouseId: (string) Str::uuid(),
            idempotencyKey: 'key-contract-1',
            lines: [
                new StockReceiptLineRequest(
                    purchaseOrderLineId: (string) Str::uuid(),
                    productId: (string) Str::uuid(),
                    unitCode: 'UN',
                    quantity: '5.000',
                    receiptLineReference: 'REC-2026-0001-L1',
                ),
            ],
        );

        $result = $receiver->receive((string) Str::uuid(), $request);
        $this->assertArrayHasKey('REC-2026-0001-L1', $result->movementReferences);

        $receiver->rejectNext('inventory.warehouse_inactive', 'Entrepôt fermé');
        $this->expectException(StockReceptionRejectedException::class);
        $receiver->receive((string) Str::uuid(), $request);
    }
}
