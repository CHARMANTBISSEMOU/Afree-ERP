<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Inventory\Application\StockAlertService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspacePrioritiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_priorities_appear_only_when_actionable_and_disappear_when_resolved(): void
    {
        $org = $this->startWorkspace();
        [$product, $warehouse, $purchase, $line] = $this->draftOrder();

        $customer = $this->postJson(route('partners.customers.store'), [
            'kind' => 'company', 'name' => 'Client recette', 'is_customer' => true,
        ])->assertCreated()->json('data.id');

        $this->makeInvoice($org, $customer, 'DRAFT-IGNORED', 'draft', now()->subWeek()->toDateString());
        $this->makeInvoice($org, $customer, 'DUE-TODAY', 'issued', now()->toDateString());
        $this->makeInvoice($org, $customer, 'FUTURE-INVOICE', 'issued', now()->addDay()->toDateString());
        $this->makeInvoice($org, $customer, 'CANCELLED-IGNORED', 'cancelled', now()->subWeek()->toDateString());
        $credited = $this->makeInvoice($org, $customer, 'CREDITED-IGNORED', 'partially_credited', now()->subWeek()->toDateString());
        DB::table('billing_credit_notes')->insert([
            'id' => Str::uuid()->toString(), 'organization_id' => $org, 'invoice_id' => $credited,
            'number' => 'CREDIT-RECETTE', 'status' => 'issued', 'reason' => 'Recette', 'currency' => 'XAF',
            'amount' => 5000, 'idempotency_key' => 'credit-recette', 'issued_at' => now(),
        ]);
        $this->get('/accueil')->assertOk()->assertDontSee('data-home-priorities', false);

        $overdue = $this->makeInvoice($org, $customer, 'OVERDUE-RECETTE', 'issued', now()->subDay()->toDateString());
        $this->postJson('/api/v1/purchase/orders/'.$purchase.'/submit')->assertOk()->assertJsonPath('data.status', 'open');
        app(StockAlertService::class)->raise($org, $product, $warehouse, '0', '2');

        $receiptList = route('purchase.receipts.index');
        $overdueList = route('billing.receivables.index', ['state' => 'overdue']);
        $alertList = route('inventory.alerts.index');
        $cards = ['data-home-priority="overdue-invoices"', 'data-home-priority="pending-receipts"', 'data-home-priority="stock-alerts"'];
        $this->get('/accueil')->assertOk()
            ->assertSeeInOrder($cards, false)
            ->assertSee('À traiter maintenant')
            ->assertSee('href="'.$receiptList.'"', false)
            ->assertSee('href="'.$overdueList.'"', false)
            ->assertSee('href="'.$alertList.'"', false);
        $this->get($receiptList)->assertOk()->assertSee(route('purchase.orders.show', $purchase));
        $this->get($overdueList)->assertOk()->assertSee('OVERDUE-RECETTE')
            ->assertDontSee('CREDITED-IGNORED')->assertDontSee('DUE-TODAY')->assertDontSee('FUTURE-INVOICE');
        $this->get($alertList)->assertOk()->assertSee('RIZ-HOME');

        foreach (['2', '3'] as $quantity) {
            $this->postJson('/api/v1/purchase/orders/'.$purchase.'/receipts', [
                'warehouse_id' => $warehouse, 'idempotency_key' => 'reception-priorite-'.$quantity,
                'lines' => [['purchase_order_line_id' => $line, 'quantity' => $quantity]],
            ])->assertCreated();
            $home = $this->get('/accueil')->assertOk();
            $quantity === '2' ? $home->assertSee($cards[1], false) : $home->assertDontSee($cards[1], false);
        }
        foreach ([2000, 3000] as $amount) {
            $this->post(route('billing.payments.store'), [
                'customer_id' => $customer, 'payment_date' => now()->toDateString(), 'currency' => 'XAF',
                'method_code' => 'cash', 'idempotency_key' => 'paiement-priorite-'.$amount, 'amount' => $amount,
                'allocations' => [['invoice_id' => $overdue, 'amount' => $amount]],
            ])->assertRedirect()->assertSessionHasNoErrors();
            $home = $this->get('/accueil')->assertOk();
            $amount === 2000 ? $home->assertSee($cards[0], false) : $home->assertDontSee($cards[0], false);
        }
        $this->post(route('inventory.alerts.acknowledge_all'))->assertRedirect($alertList);
        $this->get('/accueil')->assertOk()->assertDontSee('data-home-priorities', false);
    }

    public function test_priority_data_is_not_read_by_an_unauthorized_user_and_never_crosses_workspace(): void
    {
        $org = $this->startWorkspace();
        [$product, $warehouse, $purchase] = $this->draftOrder();
        $this->postJson('/api/v1/purchase/orders/'.$purchase.'/submit')->assertOk();
        app(StockAlertService::class)->raise($org, $product, $warehouse, '0', '2');
        $this->makeInvoice($org, Str::uuid()->toString(), 'PRIVATE-PAYMENT', 'issued', now()->subWeek()->toDateString());
        $this->get('/accueil')->assertOk()->assertSee('data-home-priorities', false);
        $limited = User::factory()->create();
        $this->addMember($limited, $org, [
            'afree.home.read', 'afree.modules.afree_billing.read', 'afree.modules.afree_purchases.read',
            'purchase.receipt.create', 'afree.modules.afree_stock.read',
        ]);
        $this->actingAs($limited)->withSession(['organization_id' => $org]);
        // Receipts alone is not enough to follow the queue into the order.
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/accueil')->assertOk()->assertDontSee('data-home-priorities', false);
        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();
        foreach (['purchase_orders', 'billing_invoices', 'inventory_stock_alerts'] as $table) {
            $this->assertStringNotContainsString($table, $queries);
        }
        $this->get(route('purchase.orders.show', $purchase))->assertForbidden();
        $this->get(route('billing.receivables.index'))->assertForbidden();
        $this->get(route('inventory.alerts.index'))->assertForbidden();

        $other = Str::uuid()->toString();
        DB::table('base_organizations')->insert(['id' => $other, 'key' => 'priorites-autre']);
        app(ModuleLifecycle::class)->enablePreviews($other);
        $this->addMember($limited, $other, [
            'afree.home.read', 'afree.modules.afree_billing.read', 'billing.payment.read',
            'afree.modules.afree_purchases.read', 'purchase.receipt.create', 'purchase.order.read',
            'afree.modules.afree_stock.read', 'inventory.stock.read',
        ]);
        $this->withSession(['organization_id' => $other])->get('/accueil')->assertOk()
            ->assertDontSee('data-home-priorities', false);
        $this->get(route('billing.receivables.index', ['state' => 'overdue']))->assertOk()->assertDontSee('PRIVATE-PAYMENT');
        $this->getJson('/api/v1/purchase/orders/'.$purchase)->assertNotFound();
    }

    private function startWorkspace(): string
    {
        $this->post('/premier-demarrage', [
            'workspace' => 'dorf-priorites', 'name' => 'Dorf Super', 'email' => 'priorites@example.invalid',
            'password' => 'supermarche-recette', 'password_confirmation' => 'supermarche-recette',
        ])->assertRedirect('/accueil')->assertSessionHasNoErrors();
        foreach (['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales', 'afree_billing'] as $module) {
            $this->post("/modules/{$module}/installer")->assertRedirect("/modules/{$module}/prete")->assertSessionHasNoErrors();
        }

        return (string) DB::table('base_organizations')->where('key', 'dorf-priorites')->value('id');
    }

    /** @return array{string, string, string, string} */
    private function draftOrder(): array
    {
        $unit = $this->postJson('/api/v1/catalog/units', ['name' => 'Sac', 'code' => 'SAC'])
            ->assertCreated()->json('id');
        $product = $this->postJson('/api/v1/catalog/products', [
            'sku' => 'RIZ-HOME', 'name' => 'Sac de riz', 'type' => 'stockable', 'unit_id' => $unit,
        ])->assertCreated()->json('id');
        $warehouse = $this->postJson('/api/v1/inventory/warehouses', [
            'code' => 'DEPOT', 'name' => 'Dépôt Dorf Super', 'is_default' => true,
        ])->assertCreated()->json('data.id');
        $supplier = $this->postJson(route('partners.suppliers.store'), [
            'kind' => 'company', 'name' => 'Fournisseur recette', 'is_supplier' => true,
        ])->assertCreated()->json('data.id');
        $purchase = $this->postJson('/api/v1/purchase/orders', [
            'supplier_id' => $supplier, 'lines' => [['product_id' => $product, 'ordered_qty' => '5', 'negotiated_unit_price' => '3200']],
        ])->assertCreated();

        return [$product, $warehouse, $purchase->json('data.id'), $purchase->json('data.lines.0.id')];
    }

    private function makeInvoice(string $org, string $customer, string $number, string $status, string $dueDate): string
    {
        return BillingInvoice::query()->create([
            'organization_id' => $org, 'customer_id' => $customer, 'customer_name' => 'Client recette',
            'source' => 'manual', 'number' => $number, 'status' => $status, 'currency' => 'XAF',
            'issue_date' => now()->subWeeks(2)->toDateString(), 'due_date' => $dueDate,
            'subtotal_amount' => 5000, 'total_amount' => 5000,
        ])->id;
    }

    private function addMember(User $user, string $org, array $permissions): void
    {
        $member = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $org]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'recette-'.Str::uuid()]);
        DB::table('base_membership_roles')->insert(['membership_id' => $member, 'role_id' => $role]);
        foreach ($permissions as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            DB::table('base_role_permissions')->insert([
                'role_id' => $role, 'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }
    }
}
