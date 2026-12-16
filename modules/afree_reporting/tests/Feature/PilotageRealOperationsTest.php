<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Reporting\Application\Report\ReportDataSource;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PilotageRealOperationsTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_real_sale_invoice_payment_and_credit_reach_reports_and_exports_once(): void
    {
        config(['reporting.data_mode' => 'facts']);
        $org = $this->createOrganization();
        foreach (['afree_partners', 'afree_sales', 'afree_billing', 'afree_reports'] as $module) {
            $this->setModuleState($org, $module, 'active');
        }
        $permissions = [
            ModuleLifecycle::permission('afree_sales'), 'inventory.warehouse.manage', 'inventory.stock.read', 'inventory.movement.create',
            'sales.quote.read', 'sales.quote.create', 'sales.quote.update', 'sales.quote.send',
            'sales.quote.accept', 'sales.quote.reject', 'sales.order.create', 'sales.order.read',
            'sales.order.validate', 'sales.delivery.create',
            ModuleLifecycle::permission('afree_billing'), 'billing.invoice.issue', 'billing.invoice.read',
            'billing.payment.create', 'billing.payment.read', 'billing.creditnote.create',
            ModuleLifecycle::permission('afree_reports'), 'reporting.report.run', 'reporting.export.run', 'reporting.dashboard.read', 'reporting.kpi.read',
        ];
        $this->loginWithPermissions($org, $permissions);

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
        $initialStock = [
            'type' => 'receipt', 'quantity' => '39', 'product_id' => $product,
            'warehouse_id' => $warehouse, 'reason' => 'Stock initial de la recette',
        ];
        foreach ([1, 2] as $replay) {
            $this->postJson('/api/v1/inventory/movements', $initialStock, ['Idempotency-Key' => 'pilotage-stock-initial'])
                ->assertCreated();
        }
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 1);
        $this->assertDatabaseHas('reporting_fact_stock_movements', [
            'organization_id' => $org, 'item_id' => $product, 'warehouse_id' => $warehouse,
            'movement_type' => 'receipt', 'quantity' => 39,
        ]);

        // Configure the warehouse threshold before any reservation; Pilotage's
        // default threshold is also 10, so the shipment must publish the alert.
        $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $product, 'warehouse_id' => $warehouse, 'alert_threshold' => '10',
        ])->assertOk();
        $this->assertDatabaseCount('reporting_alerts', 0);

        // Les clients et produits de départ sont des fixtures. Toutes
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
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 39, 'reserved_qty' => 30,
        ]);
        $this->assertDatabaseHas('reporting_fact_sales', ['order_id' => $order->id, 'amount' => 75000]);
        $this->assertDatabaseCount('reporting_fact_sales', 1);
        $line = DB::table('sales_order_lines')->where('order_id', $order->id)->sole();
        $this->assertNotEmpty($line->reservation_reference);

        $this->get(route('sales.deliveries.index'))->assertOk()->assertSee($order->number);
        $deliveryUrl = route('sales.deliveries.store', ['orderId' => $order->id]);
        $payload = ['idempotency_key' => 'recette-cahiers-20', 'quantities' => [$line->id => '20']];
        $first = $this->post($deliveryUrl, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($deliveryUrl, $payload)->assertRedirect($first->headers->get('Location'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => 'partially_delivered']);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 19, 'reserved_qty' => 10,
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 2);
        $this->assertDatabaseCount('reporting_alerts', 1);
        $this->assertDatabaseHas('reporting_alerts', [
            'organization_id' => $org, 'rule_code' => 'low_stock', 'status' => 'open',
        ]);
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org, 'order_id' => $order->id, 'status' => 'draft', 'total_amount' => 50000,
        ]);

        $invoice = BillingInvoice::query()->where('organization_id', $org)->where('order_id', $order->id)->sole();
        $issueUrl = route('billing.api.invoices.issue', ['invoice' => $invoice->id]);
        $issue = $this->postJson($issueUrl)->assertCreated()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.total_amount', 50000);
        $number = $issue->json('data.number');
        self::assertNotEmpty($number);
        $this->postJson($issueUrl)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('data.number', $number);

        $payment = [
            'customer_id' => $customer, 'payment_date' => now()->toDateString(), 'method_code' => 'cash',
            'amount' => 20000, 'currency' => 'XAF', 'idempotency_key' => 'facture-papeterie-partiel',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 20000]],
        ];
        $this->postJson('/api/v1/billing/payments', $payment)->assertCreated();
        $this->postJson('/api/v1/billing/payments', $payment)->assertOk()->assertJsonPath('meta.replayed', true);
        self::assertEquals(30000, $invoice->fresh()->computedBalanceAmount());
        self::assertSame('partially_paid', $invoice->fresh()->status);


        $filter = ReportFilter::fromArray([
            'date_from' => now()->subDay()->toDateString(), 'date_to' => now()->addDay()->toDateString(), 'timezone' => 'Africa/Douala',
        ]);
        $source = app(ReportDataSource::class);
        $this->assertSame(30000, $source->build(ReportCode::InvoicesPayments, $org, $filter)->summary['remaining_total']);
        $creditUrl = route('billing.api.invoices.credit-notes.store', ['invoice' => $invoice->id]);
        $creditPayload = ['amount' => 5000, 'reason' => 'Retour de cahiers', 'idempotency_key' => 'avoir-pilotage'];
        $creditId = $this->postJson($creditUrl, $creditPayload)->assertCreated()->json('data.id');
        $this->postJson($creditUrl, $creditPayload)->assertOk()
            ->assertJsonPath('replayed', true)->assertJsonPath('data.id', $creditId);
        $this->assertDatabaseCount('reporting_fact_credits', 1);
        $this->assertDatabaseCount('reporting_fact_payments', 1);
        $this->assertSame(25000, $invoice->fresh()->computedBalanceAmount());
        $result = $source->build(ReportCode::InvoicesPayments, $org, $filter);
        $this->assertSame(['invoiced_total' => 50000, 'paid_total' => 20000, 'remaining_total' => 25000], $result->summary);
        $this->assertSame(['orders_count' => 1, 'total_amount' => 75000], $source->build(ReportCode::Sales, $org, $filter)->summary);
        $this->getJson('/api/v1/reporting/reports/invoices_payments/export?'.http_build_query($filter->toArray()+['format' => 'csv']))
            ->assertOk()->assertSee('50000,20000,25000', false);
        $pdf = $this->get('/api/v1/reporting/reports/invoices_payments/export?'.http_build_query($filter->toArray()+['format' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('25000', $pdf->getContent());
        $invoiceReportUrl = route('reporting.reports.show', ['code' => 'invoices_payments'] + $filter->toArray());
        $salesReportUrl = route('reporting.reports.show', ['code' => 'sales'] + $filter->toArray());
        $invoiceUrl = route('billing.invoices.show', ['invoice' => $invoice->id]);
        $orderUrl = route('sales.orders.show', ['orderId' => $order->id]);
        $invoiceReport = $this->get($invoiceReportUrl)->assertOk()->assertSee('25 000');
        $invoiceReport->assertSee('href="'.$invoiceUrl.'"', false);
        $this->get($salesReportUrl)->assertOk()->assertSee('href="'.$orderUrl.'"', false);
        $this->get($invoiceUrl)->assertOk()->assertSee($number);
        $this->get($orderUrl)->assertOk()->assertSee($order->number);
        $this->assertArrayNotHasKey('sourceDocumentIds', $result->toArray());

        $this->loginWithPermissions($org, [
            ModuleLifecycle::permission('afree_reports'), 'reporting.report.run', 'sales.order.read',
        ]);
        $this->get($invoiceReportUrl)->assertOk()->assertSee($number)->assertDontSee('href="'.$invoiceUrl.'"', false);
        $this->get($salesReportUrl)->assertOk()->assertSee($order->number)->assertDontSee('href="'.$orderUrl.'"', false);
        $this->get($invoiceUrl)->assertForbidden();
        $this->get($orderUrl)->assertForbidden();

        $this->loginWithPermissions($org, $permissions);

        $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $product, 'warehouse_id' => $warehouse, 'alert_threshold' => '10',
        ])->assertOk();
        $movement = ['type' => 'issue', 'quantity' => '1', 'product_id' => $product, 'warehouse_id' => $warehouse, 'reason' => 'Recette Pilotage'];
        foreach ([1, 2] as $replay) {
            $this->postJson('/api/v1/inventory/movements', $movement, ['Idempotency-Key' => 'pilotage-baisse-stock'])->assertCreated();
        }

        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('reporting_fact_stock_movements', 3);
        $this->assertDatabaseHas('reporting_fact_stock_movements', [
            'organization_id' => $org, 'item_id' => $product, 'warehouse_id' => $warehouse,
            'movement_type' => 'issue', 'quantity' => 1,
        ]);

        $screen = http_build_query($filter->toArray());
        $this->getJson('/api/v1/reporting/kpis?'.$screen)->assertOk()
            ->assertJsonPath('data.values.invoiced_total', 50000)
            ->assertJsonPath('data.values.paid_total', 20000)
            ->assertJsonPath('data.values.remaining_total', 25000)
            ->assertJsonPath('data.values.orders_count', 1)
            ->assertJsonPath('data.values.stock_low_count', 1);
        $this->get('/espace/afree_reports/tableau-de-bord?'.$screen)->assertOk()
            ->assertViewHas('data', fn (array $data): bool => $data['values']['remaining_total'] === 25000)
            ->assertSeeText("25\u{202F}000 XAF");

        $this->travelTo(now()->addDays(40));
        $events = app(DetectOverdueInvoicesService::class)->handle($org);
        $this->assertCount(1, $events);
        event($events[0]);
        $this->assertDatabaseCount('reporting_overdue_candidates', 1);
        $this->assertDatabaseHas('reporting_alerts', ['organization_id' => $org, 'source_id' => $invoice->id,
            'rule_code' => 'overdue_invoice', 'status' => 'open']);
        $this->assertSame(1, DB::table('reporting_alerts')->where('rule_code', 'overdue_invoice')->count());
        app(\Afree\Reporting\Application\Alert\CloseAlert::class)->handle($org, 'overdue_invoice', $invoice->id);
        event($events[0]);
        app(\Afree\Reporting\Application\Alert\ReviewOverdueInvoices::class)->handle();
        $this->assertSame(1, DB::table('reporting_alerts')->where('rule_code', 'overdue_invoice')->count());
        $this->assertDatabaseHas('reporting_alerts', ['source_id' => $invoice->id, 'status' => 'closed']);
        $this->travelBack();

        $other = $this->createOrganization(activateCatalog: false, activateInventory: false);
        $this->setModuleState($other, 'afree_reports', 'active');
        $this->loginWithPermissions($other, $permissions, includeCatalog: false);
        $this->getJson('/api/v1/reporting/kpis?'.$screen)->assertOk()
            ->assertJsonPath('data.sources.sales.state', 'unavailable')
            ->assertJsonPath('data.sources.invoices.state', 'unavailable')
            ->assertJsonPath('data.sources.stock.state', 'unavailable')
            ->assertJsonPath('data.values.orders_count', null)
            ->assertJsonPath('data.values.remaining_total', null)
            ->assertJsonPath('data.values.stock_low_count', null);
        $this->get('/espace/afree_reports/tableau-de-bord?'.$screen)
            ->assertOk()->assertSee('Données indisponibles')->assertDontSee('25 000');

    }
}
