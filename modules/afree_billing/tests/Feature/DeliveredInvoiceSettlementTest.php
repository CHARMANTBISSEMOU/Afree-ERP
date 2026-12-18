<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DeliveredInvoiceSettlementTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_real_delivery_issues_a_pdf_and_settles_with_two_payments(): void
    {
        $org = $this->createOrganization();
        foreach (['afree_partners', 'afree_sales', 'afree_billing'] as $module) {
            $this->setModuleState($org, $module, 'active');
        }
        $operator = $this->loginWithPermissions($org, [
            ModuleLifecycle::permission('afree_sales'), 'inventory.warehouse.manage',
            'sales.quote.read', 'sales.quote.create', 'sales.quote.update', 'sales.quote.send',
            'sales.quote.accept', 'sales.quote.reject', 'sales.order.create', 'sales.order.read',
            'sales.order.validate', 'sales.delivery.create',
            ModuleLifecycle::permission('afree_billing'), 'billing.invoice.issue', 'billing.invoice.read',
            'billing.payment.create', 'billing.payment.read',
        ]);

        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'raison_sociale' => 'Papeterie Recette',
            'numero_identification' => 'NIU-RECETTE', 'adresse' => 'Adresse Emission',
            'devise' => 'XAF', 'cree_le' => now(), 'modifie_le' => now(),
        ]);
        $product = $this->createCatalogProduct($this->createCatalogUnit(), ['standard_price' => '2500']);
        $warehouse = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'DEPOT', 'name' => 'Dépôt papeterie', 'is_default' => true,
        ])->assertCreated()->json('data.id');
        $customer = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $customer, 'organization_id' => $org, 'reference' => 'CLI-RECETTE',
            'kind' => 'company', 'name' => 'École des Acacias', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_stock_levels')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product,
            'warehouse_id' => $warehouse, 'physical_qty' => '40.000', 'reserved_qty' => '0.000',
            'product_archived' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Les clients, produits et stocks de départ sont des fixtures. Toutes
        // les écritures du parcours commercial passent ensuite par les routes réelles.
        $this->get(route('sales.quotes.index'))->assertOk();
        $this->post(route('sales.quotes.store'), [
            'customer_id' => $customer, 'valid_until' => now()->addDays(15)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '30', 'discount_percent' => '0']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $quote = DB::table('sales_quotes')->where('organization_id', $org)->sole();
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $quote->id, 'quantity' => 30]);
        $this->post(route('sales.quotes.send', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('sales.quotes.accept', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('sales.quotes.show', ['quoteId' => $quote->id]))->assertOk();
        $this->post(route('sales.orders.from-quote', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $order = DB::table('sales_orders')->where('organization_id', $org)->where('quote_id', $quote->id)->sole();
        $this->assertSame('draft', $order->status);
        $this->post(route('sales.orders.validate', ['orderId' => $order->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => 'validated']);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 40, 'reserved_qty' => 30,
        ]);
        $line = DB::table('sales_order_lines')->where('order_id', $order->id)->sole();
        $this->assertNotEmpty($line->reservation_reference);

        $this->assertDatabaseCount('billing_invoices', 0);
        $this->get(route('sales.deliveries.index'))->assertOk()->assertSee($order->number);
        $deliveryUrl = route('sales.deliveries.store', ['orderId' => $order->id]);
        $payload = ['idempotency_key' => 'recette-cahiers-20', 'quantities' => [$line->id => '20']];
        $first = $this->post($deliveryUrl, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($deliveryUrl, $payload)->assertRedirect($first->headers->get('Location'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => 'partially_delivered']);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 20, 'reserved_qty' => 10,
        ]);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org, 'order_id' => $order->id, 'status' => 'draft', 'total_amount' => 50000,
        ]);

        $invoice = BillingInvoice::query()->where('organization_id', $org)->where('order_id', $order->id)->sole();
        self::assertNull($invoice->number);
        $deliveryDetailUrl = $first->headers->get('Location');
        $invoiceDetailUrl = route('billing.invoices.show', ['invoice' => $invoice->id]);
        $orderDetailUrl = route('sales.orders.show', ['orderId' => $order->id]);
        $paymentFormUrl = route('billing.payments.create', ['invoice_id' => $invoice->id]);
        $issueWebUrl = route('billing.invoices.issue', ['invoice' => $invoice->id]);
        $this->get($invoiceDetailUrl)->assertOk()
            ->assertSeeText('Ce brouillon n’a pas de numéro définitif.')
            ->assertSee($issueWebUrl)
            ->assertSee($orderDetailUrl)->assertSeeText($order->number)
            ->assertDontSee($paymentFormUrl);
        $this->get($orderDetailUrl)->assertOk();
        $this->get($deliveryDetailUrl)->assertOk()->assertSee($invoiceDetailUrl)
            ->assertSeeText('Ouvrir le brouillon de facture');
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']);
        $this->get($deliveryDetailUrl)->assertOk()->assertDontSee($invoiceDetailUrl);
        $this->get($invoiceDetailUrl)->assertForbidden();
        $this->loginWithPermissions($org, ['billing.invoice.read']);
        $this->get($invoiceDetailUrl)->assertOk()->assertDontSee($issueWebUrl);
        $this->post($issueWebUrl)->assertForbidden();
        $this->actingAs($operator);
        $this->followingRedirects()->post($issueWebUrl)
            ->assertOk()->assertSeeText('La facture a été émise.')
            ->assertSeeText('Reste à payer : 50 000 FCFA');
        $issueUrl = route('billing.api.invoices.issue', ['invoice' => $invoice->id]);
        $number = $invoice->fresh()->number;
        self::assertNotEmpty($number);
        $this->get($deliveryDetailUrl)->assertOk()->assertSee($invoiceDetailUrl)->assertSeeText('Voir la facture '.$number);
        $this->postJson($issueUrl)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('data.number', $number);

        $pdf = $this->get(route('billing.api.invoices.pdf', ['invoice' => $invoice->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $pdf->getContent());
        self::assertStringContainsString('Adresse Emission', $pdf->getContent());

        $this->get($invoiceDetailUrl)->assertOk()->assertSee($paymentFormUrl);
        $this->get($paymentFormUrl)->assertOk()
            ->assertViewHas('selectedInvoiceId', $invoice->id)
            ->assertViewHas('selectedCustomerId', $customer);

        $this->loginWithPermissions($org, ['billing.invoice.read', 'billing.payment.read', ModuleLifecycle::permission('afree_billing')]);
        $this->get($invoiceDetailUrl)->assertOk()->assertDontSee($paymentFormUrl)->assertDontSee($orderDetailUrl);
        $this->get($paymentFormUrl)->assertForbidden();
        $this->get($orderDetailUrl)->assertForbidden();
        $this->actingAs($operator);

        $payment = [
            'customer_id' => $customer, 'payment_date' => now()->toDateString(), 'method_code' => 'cash',
            'amount' => 20000, 'currency' => 'XAF', 'idempotency_key' => 'facture-papeterie-partiel',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 20000]],
        ];
        $this->postJson('/api/v1/billing/payments', $payment)->assertCreated();
        $this->postJson('/api/v1/billing/payments', $payment)->assertOk()->assertJsonPath('meta.replayed', true);
        self::assertEquals(30000, $invoice->fresh()->computedBalanceAmount());
        self::assertSame('partially_paid', $invoice->fresh()->status);
        $this->get($invoiceDetailUrl)->assertOk()
            ->assertSeeText('Reste à payer : 30 000 FCFA')->assertSee($paymentFormUrl);

        $payment['amount'] = 30000;
        $payment['idempotency_key'] = 'facture-papeterie-solde';
        $payment['allocations'][0]['amount'] = 30000;
        $this->postJson('/api/v1/billing/payments', $payment)->assertCreated();
        self::assertEquals(0, $invoice->fresh()->computedBalanceAmount());
        self::assertSame('paid', $invoice->fresh()->status);
        $this->assertDatabaseCount('billing_payments', 2);
        $this->assertDatabaseCount('billing_payment_allocations', 2);
        $this->get($invoiceDetailUrl)->assertOk()
            ->assertSeeText('Aucun paiement supplémentaire n’est attendu.')->assertDontSee($paymentFormUrl);
    }
}
