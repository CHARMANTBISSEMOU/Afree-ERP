<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class QuoteToInvoiceFlowTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_quote_to_partial_delivery_from_real_screens(): void
    {
        $org = $this->createOrganization();
        foreach (['afree_partners', 'afree_sales', 'afree_billing'] as $module) {
            $this->setModuleState($org, $module, 'active');
        }
        $full = [
            ModuleLifecycle::permission('afree_sales'), 'inventory.warehouse.manage',
            'sales.quote.read', 'sales.quote.create', 'sales.quote.update', 'sales.quote.send',
            'sales.quote.accept', 'sales.quote.reject', 'sales.order.create', 'sales.order.read',
            'sales.order.validate', 'sales.delivery.create', 'billing.invoice.read',
            ModuleLifecycle::permission('afree_billing'),
        ];
        $this->loginWithPermissions($org, $full);

        $product = $this->createCatalogProduct($this->createCatalogUnit());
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
        $quotePage = route('sales.quotes.show', $quote->id);
        $this->get($quotePage)->assertOk()->assertSee('Marquer comme envoyé')->assertSee('n’envoie aucun e-mail');
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $quote->id, 'quantity' => 30]);
        $this->post(route('sales.quotes.send', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($quotePage)->assertOk()->assertSee('Attendez la réponse du client');
        $this->post(route('sales.quotes.accept', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($quotePage)->assertOk()->assertSee('Créer la commande');
        $this->post(route('sales.orders.from-quote', ['quoteId' => $quote->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $order = DB::table('sales_orders')->where('organization_id', $org)->where('quote_id', $quote->id)->sole();
        $this->assertSame('draft', $order->status);
        $orderPage = route('sales.orders.show', $order->id);
        $this->get($quotePage)->assertOk()->assertSee($orderPage)->assertDontSee('Créer la commande');
        $this->get($orderPage)->assertOk()->assertSee('Valider et réserver le stock')->assertSee($quotePage);
        $this->post(route('sales.orders.validate', ['orderId' => $order->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => 'validated']);
        $this->assertDatabaseHas('inventory_stock_levels', [
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 40, 'reserved_qty' => 30,
        ]);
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
            'organization_id' => $org, 'product_id' => $product, 'physical_qty' => 20, 'reserved_qty' => 10,
        ]);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org, 'order_id' => $order->id, 'status' => 'draft', 'total_amount' => 20000,
        ]);
        $firstDelivery = $first->headers->get('Location');
        $this->get($orderPage)->assertOk()->assertSee('Préparer la livraison')->assertSee($firstDelivery);
        $this->get($firstDelivery)->assertOk()->assertSee('École des Acacias')->assertSee($orderPage)
            ->assertSee('Ouvrir le brouillon de facture');

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->get($quotePage)->assertOk()->assertDontSee($orderPage)->assertDontSee('Créer la commande');
        $this->get($orderPage)->assertForbidden();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']);
        $this->get($orderPage)->assertOk()->assertDontSee($quotePage)->assertDontSee('Préparer la livraison')->assertSee($firstDelivery);
        $this->get($firstDelivery)->assertOk()->assertDontSee('Ouvrir le brouillon de facture');

        $this->loginWithPermissions($org, $full);
        $second = $this->post($deliveryUrl, ['idempotency_key' => 'recette-cahiers-10', 'quantities' => [$line->id => '10']])
            ->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($orderPage)->assertOk()->assertSee('Tout a été livré')->assertSee($firstDelivery)->assertSee($second)
            ->assertDontSee('Préparer la livraison');
    }
}
