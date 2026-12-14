<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchaseProcurementTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/purchase';

    private const REORDER = self::API.'/reorder-suggestions';

    private const QUOTES = self::API.'/quote-requests';

    public function test_reorder_suggestions_follow_real_stock_alerts_and_current_levels(): void
    {
        $org = $this->createOrganization();
        $product = $this->createProduct($org);
        $warehouse = $this->warehouse($org);
        $foreignWarehouse = $this->warehouse($this->createOrganization());
        $this->stockUser($org);
        $level = ['product_id' => $product, 'warehouse_id' => $warehouse];
        $this->putJson('/api/v1/inventory/stock/threshold', $level + ['alert_threshold' => '10'])->assertOk();
        $this->putJson('/api/v1/inventory/stock/threshold', $level + ['alert_threshold' => '10'])->assertOk();
        $this->postJson('/api/v1/inventory/movements', $level + [
            'type' => 'receipt', 'quantity' => '4', 'reason' => 'Entrée de recette',
        ], ['Idempotency-Key' => 'reorder-receipt-4'])->assertCreated();

        $this->actingAsWithPermissions($org, []);
        $this->getJson(self::REORDER)->assertForbidden();
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->getJson(self::REORDER.'?warehouse_id='.$foreignWarehouse)
            ->assertNotFound()->assertJsonPath('code', 'purchase.warehouse_not_found');
        $this->getJson(self::REORDER.'?warehouse_id='.$warehouse)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_id', $product)
            ->assertJsonPath('data.0.warehouse_id', $warehouse)
            ->assertJsonPath('data.0.available_quantity', '4.000')
            ->assertJsonPath('data.0.alert_threshold', '10.000')
            ->assertJsonPath('data.0.suggested_quantity', '6.000');
        $this->get(route('purchase.reorder.index'))->assertOk()->assertSee('6.000');
        $this->assertDatabaseCount('purchase_orders', 0);

        $this->stockUser($org);
        $this->postJson('/api/v1/inventory/movements', $level + [
            'type' => 'receipt', 'quantity' => '6', 'reason' => 'Entrée de recette',
        ], ['Idempotency-Key' => 'reorder-receipt-6'])->assertCreated();
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->getJson(self::REORDER)->assertOk()->assertJsonCount(0, 'data');

        $this->setModuleState($org, 'afree_inventory', 'inactive');
        $this->getJson(self::REORDER)->assertStatus(503)->assertJsonPath('code', 'purchase.stock_unavailable');
        $this->get(route('purchase.reorder.index'))->assertStatus(503)->assertSee('Stocks est indisponible');
    }

    public function test_quotes_use_real_references_and_convert_one_selected_offer_into_one_draft(): void
    {
        $org = $this->createOrganization();
        $supplier = $this->createSupplier($org, 'Papeterie A');
        $otherSupplier = $this->createSupplier($org, 'Papeterie B');
        $product = $this->createProduct($org);
        $otherOrg = $this->createOrganization();
        $foreignSupplier = $this->createSupplier($otherOrg);
        $foreignProduct = $this->createProduct($otherOrg);
        $quote = [
            'title' => 'Ramettes pour le bureau', 'currency' => 'XAF',
            'supplier_ids' => [$supplier, $otherSupplier],
            'lines' => [['product_id' => $product, 'quantity' => '10']],
        ];

        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->postJson(self::QUOTES, $quote)->assertForbidden();
        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.order.create', 'purchase.order.submit']);
        $this->get(route('purchase.quotes.create'))->assertOk()->assertSee('Papeterie A')->assertSee('PAP-001');
        $this->postJson(self::QUOTES, array_replace($quote, ['supplier_ids' => [$foreignSupplier]]))
            ->assertUnprocessable()->assertJsonPath('code', 'purchase.quote_supplier_unavailable');
        $this->postJson(self::QUOTES, array_replace($quote, ['lines' => [['product_id' => $foreignProduct, 'quantity' => '1']]]))
            ->assertUnprocessable()->assertJsonPath('code', 'purchase.quote_product_unavailable');

        $quoteId = $this->postJson(self::QUOTES, $quote)->assertCreated()->json('data.id');
        $url = self::QUOTES.'/'.$quoteId;
        $this->get(route('purchase.quotes.show', $quoteId))->assertOk()->assertSee('En attente de réponse');
        $this->assertDatabaseCount('purchase_orders', 0);

        $offer = ['lines' => [['product_id' => $product, 'unit_price' => '75.50', 'tax_rate' => '10']]];
        $selected = $url.'/offers/'.$supplier;
        $alternative = $url.'/offers/'.$otherSupplier;
        $this->postJson($selected.'/convert')->assertUnprocessable()->assertJsonPath('code', 'purchase.quote_offer_missing');
        $this->postJson($url.'/offers/'.$foreignSupplier, $offer)->assertNotFound();
        $this->postJson($selected, ['lines' => [['product_id' => $foreignProduct, 'unit_price' => '1']]])
            ->assertUnprocessable()->assertJsonPath('code', 'purchase.quote_incomplete_offer');
        $this->postJson($selected, $offer)->assertOk()->assertJsonPath('data.offers.'.$supplier.'.total_incl_tax', '830.50');
        $this->postJson($alternative, $offer)->assertOk();
        $this->get(route('purchase.quotes.show', $quoteId))->assertOk()->assertSee('830.50');

        $this->actingAsWithPermissions($otherOrg, ['purchase.order.read', 'purchase.order.create']);
        $this->getJson($url)->assertNotFound();
        $this->postJson($selected, $offer)->assertNotFound();
        $this->postJson($selected.'/convert')->assertNotFound();
        $this->getJson(self::QUOTES)->assertOk()->assertJsonCount(0, 'data');

        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->postJson($selected, $offer)->assertForbidden();
        $this->postJson($selected.'/convert')->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.order.create', 'purchase.order.submit']);
        $order = $this->postJson($selected.'/convert')->assertCreated()->assertJsonPath('replayed', false)->json('order_id');
        $this->postJson($selected.'/convert')->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('order_id', $order);
        $this->postJson($alternative.'/convert')->assertConflict()->assertJsonPath('code', 'purchase.quote_converted');
        $this->postJson($selected, $offer)->assertConflict();
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.selected_supplier_id', $supplier);
        $orderUrl = self::API.'/orders/'.$order;
        $this->getJson($orderUrl)->assertOk()->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.lines.0.negotiated_unit_price', '75.50')
            ->assertJsonPath('data.lines.0.ordered_qty', '10.000');
        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'/approval-rules', [
            'name' => 'Achats de bureau', 'min_amount' => '800.00', 'required_approvals' => 1,
        ])->assertCreated();
        $this->actingAsWithPermissions($org, ['purchase.order.submit']);
        $this->postJson($orderUrl.'/submit')->assertOk()->assertJsonPath('data.status', 'pending_approval');
        $this->actingAsWithPermissions($org, ['purchase.order.approve']);
        $this->postJson($orderUrl.'/approve')->assertOk()->assertJsonPath('data.status', 'open');
    }

    private function warehouse(string $org): string
    {
        $this->setModuleState($org, 'afree_inventory', 'active');
        $this->stockUser($org);

        return $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'MAIN', 'name' => 'Entrepôt principal', 'is_default' => true,
        ])->assertCreated()->json('data.id');
    }

    private function stockUser(string $org): void
    {
        $this->actingAsWithPermissions($org, [
            ModuleLifecycle::permission('afree_inventory'), 'inventory.warehouse.manage', 'inventory.movement.create',
        ]);
    }
}
