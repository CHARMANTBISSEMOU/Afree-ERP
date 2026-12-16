<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DorfSuperBusinessJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_installation_runs_one_continuous_supermarket_journey(): void
    {
        $this->post('/premier-demarrage', [
            'workspace' => 'dorf-super-recette', 'name' => 'Dorf Super',
            'email' => 'dorf-super@example.invalid', 'password' => 'supermarche-recette',
            'password_confirmation' => 'supermarche-recette',
        ])->assertRedirect('/accueil')->assertSessionHasNoErrors();
        $org = (string) DB::table('base_organizations')->where('key', 'dorf-super-recette')->value('id');
        $this->putJson('/api/v1/org/profile', [
            'raison_sociale' => 'Dorf Super', 'numero_identification' => 'NIU-DORF-RECETTE',
            'adresse' => '12 rue de la Recette', 'ville' => 'Douala', 'pays' => 'Cameroun', 'devise' => 'XAF',
        ])->assertOk()->assertJsonPath('data.legal_name', 'Dorf Super');
        foreach (['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_crm', 'afree_sales', 'afree_billing', 'afree_hr', 'afree_reports'] as $module) {
            $this->post("/modules/{$module}/installer")
                ->assertRedirect("/modules/{$module}/prete")->assertSessionHasNoErrors();
        }

        $unit = $this->postJson('/api/v1/catalog/units', ['name' => 'Sac', 'code' => 'SAC'])
            ->assertCreated()->json('id');
        $product = $this->postJson('/api/v1/catalog/products', [
            'sku' => 'RIZ-5KG', 'name' => 'Sac de riz 5 kg', 'type' => 'stockable', 'unit_id' => $unit,
            'standard_price' => '5000', 'currency' => 'XAF',
        ])->assertCreated()->json('id');
        $supplier = $this->postJson(route('partners.suppliers.store'), [
            'kind' => 'company', 'name' => 'Coopérative du Littoral', 'is_supplier' => true,
        ])->assertCreated()->json('data.id');
        $warehouse = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'DEPOT', 'name' => 'Dépôt Dorf Super', 'is_default' => true,
        ])->assertCreated()->json('data.id');

        $purchase = $this->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $supplier, 'lines' => [['product_id' => $product, 'ordered_qty' => '100', 'negotiated_unit_price' => '3200']],
        ])->assertCreated();
        $purchaseUrl = '/api/v1/purchase/orders/'.$purchase->json('data.id');
        $this->postJson($purchaseUrl.'/submit')->assertOk()->assertJsonPath('data.status', 'open');
        foreach ([60, 40] as $quantity) {
            $payload = [
                'warehouse_id' => $warehouse, 'idempotency_key' => 'dorf-reception-'.$quantity,
                'lines' => [['purchase_order_line_id' => $purchase->json('data.lines.0.id'), 'quantity' => (string) $quantity]],
            ];
            $receipt = $this->postJson($purchaseUrl.'/receipts', $payload)->assertCreated();
            $this->postJson($purchaseUrl.'/receipts', $payload)->assertOk()->assertJsonPath('data.id', $receipt->json('data.id'));
            $this->assertStock($org, $product, $warehouse, $quantity === 60 ? 60 : 100, 0);
        }
        $this->getJson($purchaseUrl)->assertOk()->assertJsonPath('data.status', 'received');
        $catalogueUrl = route('catalog.products.show', $product);
        $stockUrl = route('inventory.stock.index', ['product' => $product]);
        $this->get($catalogueUrl)->assertOk()->assertSee($stockUrl);
        $this->get($stockUrl)->assertOk()->assertSee($catalogueUrl)->assertSee(route('inventory.adjustments.index'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 2);
        $this->assertDatabaseHas('reporting_fact_stock_movements', [
            'organization_id' => $org, 'item_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => 60,
        ]);
        $this->assertDatabaseHas('reporting_fact_stock_movements', [
            'organization_id' => $org, 'item_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => 40,
        ]);

        $this->post(route('crm.leads.store'), ['name' => 'Résidence Les Palmiers', 'status' => 'qualified'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $lead = (string) DB::table('crm_leads')->where('organization_id', $org)->value('id');
        $convertUrl = '/api/v1/crm/leads/'.$lead.'/convert';
        $conversion = $this->postJson($convertUrl, ['mode' => 'create'])->assertCreated();
        $customer = $conversion->json('customerId');
        $this->postJson($convertUrl, ['mode' => 'create'])->assertOk()->assertJsonPath('customerId', $customer);
        $quoteForm = route('sales.quotes.create', ['customer_id' => $customer]);
        $this->get($conversion->json('customerUrl'))->assertOk()
            ->assertSee('Résidence Les Palmiers')->assertSee($quoteForm);
        $this->get($quoteForm)->assertOk()->assertSee('Résidence Les Palmiers');
        $this->assertDatabaseCount('partners_partners', 2);

        $this->post(route('sales.quotes.store'), [
            'customer_id' => $customer, 'valid_until' => now()->addDays(14)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '15', 'discount_percent' => '0']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $quote = (string) DB::table('sales_quotes')->where('organization_id', $org)->value('id');
        foreach (['sales.quotes.send', 'sales.quotes.accept', 'sales.orders.from-quote'] as $action) {
            $this->post(route($action, $quote))->assertRedirect()->assertSessionHasNoErrors();
        }
        $order = DB::table('sales_orders')->where('organization_id', $org)->sole();
        $this->post(route('sales.orders.validate', $order->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStock($org, $product, $warehouse, 100, 15);
        $this->assertDatabaseCount('billing_invoices', 0);
        $line = (string) DB::table('sales_order_lines')->where('order_id', $order->id)->value('id');

        foreach ([10, 5] as $quantity) {
            $url = route('sales.deliveries.store', $order->id);
            $payload = ['idempotency_key' => 'dorf-livraison-'.$quantity, 'quantities' => [$line => (string) $quantity]];
            $location = $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');
            $this->post($url, $payload)->assertRedirect($location)->assertSessionHasNoErrors();
            $invoice = BillingInvoice::query()->where('organization_id', $org)->where('order_id', $order->id)
                ->where('total_amount', 5000 * $quantity)->sole();
            $this->assertSame('draft', $invoice->status);
            $this->assertNull($invoice->number);
            $this->get($location)->assertOk()->assertSee(route('billing.invoices.show', $invoice->id));
            $this->assertStock($org, $product, $warehouse, $quantity === 10 ? 90 : 85, $quantity === 10 ? 5 : 0);
        }
        $this->assertDatabaseCount('billing_invoices', 2);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 4);
        $firstInvoice = BillingInvoice::query()->where('organization_id', $org)->where('total_amount', 50000)->sole();
        $this->post(route('billing.invoices.issue', $firstInvoice->id))
            ->assertRedirect(route('billing.invoices.show', $firstInvoice->id))->assertSessionHasNoErrors();
        $this->assertNotEmpty($firstInvoice->fresh()->number);
        $this->get(route('billing.invoices.pdf', $firstInvoice->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('billing.payments.create', ['invoice_id' => $firstInvoice->id]))->assertOk()
            ->assertViewHas('selectedCustomerId', $customer);
        foreach ([20000, 30000] as $amount) {
            $payload = [
                'customer_id' => $customer, 'payment_date' => now()->toDateString(), 'method_code' => 'cash',
                'amount' => $amount, 'currency' => 'XAF', 'idempotency_key' => 'dorf-paiement-'.$amount,
                'allocations' => [['invoice_id' => $firstInvoice->id, 'amount' => $amount]],
            ];
            $paymentUrl = route('billing.payments.store');
            $payment = $this->post($paymentUrl, $payload)->assertRedirect()->assertSessionHasNoErrors();
            $this->post($paymentUrl, $payload)->assertRedirect($payment->headers->get('Location'))
                ->assertSessionHas('notice');
            $this->get($payment->headers->get('Location'))->assertOk();
            $this->assertSame($amount === 20000 ? 30000 : 0, $firstInvoice->fresh()->computedBalanceAmount());
        }
        $this->assertDatabaseCount('billing_payments', 2);
        $orderUrl = route('sales.orders.show', $order->id);
        $invoiceUrl = route('billing.invoices.show', $firstInvoice->id);
        $supplierOrderUrl = route('purchase.orders.show', $purchase->json('data.id'));
        $clientCard = $this->get(route('partners.show', $customer))->assertOk();
        $clientCard->assertSee('Historique commercial')->assertSee('Commandes de ce client')
            ->assertSee('Factures de ce client')->assertSee($orderUrl, false)->assertSee($invoiceUrl, false)
            ->assertSee($firstInvoice->fresh()->number)->assertDontSee($supplierOrderUrl, false);
        $this->get(route('partners.show', $supplier))->assertOk()
            ->assertSee('Commandes à ce fournisseur')->assertSee($supplierOrderUrl, false)
            ->assertDontSee($orderUrl, false)->assertDontSee($invoiceUrl, false);
        foreach ([$orderUrl, $invoiceUrl, $supplierOrderUrl] as $detail) {
            $this->get($detail)->assertOk();
        }
        $kpiUrl = '/api/v1/reporting/kpis?'.http_build_query([
            'date_from' => now()->subDay()->toDateString(), 'date_to' => now()->addDay()->toDateString(),
            'timezone' => 'Africa/Douala',
        ]);
        $this->getJson($kpiUrl)->assertOk()
            ->assertJsonPath('data.values.invoiced_total', 50000)
            ->assertJsonPath('data.values.paid_total', 50000)
            ->assertJsonPath('data.values.remaining_total', 0)
            ->assertJsonPath('data.values.orders_count', 1);

        $secondInvoice = BillingInvoice::query()->where('organization_id', $org)->where('total_amount', 25000)->sole();
        $secondInvoiceUrl = route('billing.invoices.show', $secondInvoice->id);
        $this->post(route('billing.invoices.issue', $secondInvoice->id))
            ->assertRedirect($secondInvoiceUrl)->assertSessionHasNoErrors();
        $credit = ['amount' => '5000', 'reason' => 'Geste commercial Dorf Super', 'idempotency_key' => 'dorf-avoir'];
        foreach ([1, 2] as $attempt) {
            $this->post(route('billing.invoices.credit-notes.store', $secondInvoice->id), $credit)
                ->assertRedirect($secondInvoiceUrl)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('billing_credit_notes', 1);
        $this->assertSame(20000, $secondInvoice->fresh()->computedBalanceAmount());
        $this->getJson($kpiUrl)->assertOk()
            ->assertJsonPath('data.values.invoiced_total', 75000)
            ->assertJsonPath('data.values.paid_total', 50000)
            ->assertJsonPath('data.values.remaining_total', 20000);

        $count = $this->postJson('/api/v1/inventory/adjustments', [
            'warehouse_id' => $warehouse, 'reason' => 'Inventaire Dorf Super',
        ])->assertCreated();
        $adjustmentId = $count->json('id');
        $adjustmentUrl = route('inventory.adjustments.show', $adjustmentId);
        $this->post(route('inventory.adjustments.lines.store', $adjustmentId), [
            'product_id' => $product, 'counted_qty' => '83', 'reason' => 'Deux sacs endommagés',
        ])->assertRedirect($adjustmentUrl)->assertSessionHasNoErrors();
        $this->assertStock($org, $product, $warehouse, 85, 0);
        foreach ([1, 2] as $attempt) {
            $this->post(route('inventory.adjustments.validate', $adjustmentId))
                ->assertRedirect($adjustmentUrl)->assertSessionHasNoErrors();
        }
        $this->assertStock($org, $product, $warehouse, 83, 0);
        $this->assertDatabaseCount('inventory_movements', 5);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 5);
        $this->assertDatabaseHas('inventory_movements', [
            'organization_id' => $org, 'type' => 'adjustment_out',
            'source_reference' => $count->json('reference'), 'quantity' => 2, 'reason' => 'Deux sacs endommagés',
        ]);

    }

    private function assertStock(string $org, string $product, string $warehouse, int $physical, int $reserved): void
    {
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'warehouse_id' => $warehouse,
            'physical_qty' => $physical, 'reserved_qty' => $reserved,
        ]);
    }
}
