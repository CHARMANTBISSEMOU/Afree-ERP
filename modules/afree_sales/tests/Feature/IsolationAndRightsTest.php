<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Afree\Sales\Contracts\Events\OrderCreated;
use Afree\Sales\Contracts\Services\OrderQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/** Scénario 4 : droits, isolation de deux entreprises, lecture par le contrat. */
final class IsolationAndRightsTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private const RIGHTS = [
        'sales.quote.read', 'sales.quote.create', 'sales.quote.send', 'sales.quote.accept',
        'sales.order.read', 'sales.order.create', 'sales.delivery.create',
    ];

    public function test_sans_droit_les_trois_ecrans_sont_refuses(): void
    {
        $org = $this->organization();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales')]);

        foreach (['sales.quotes.index', 'sales.orders.index', 'sales.deliveries.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }

    public function test_une_commande_reste_invisible_pour_une_autre_entreprise(): void
    {
        $org = $this->organization();
        $permissions = [ModuleLifecycle::permission('afree_sales'), ...self::RIGHTS];
        $this->loginWithPermissions($org, $permissions);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $customer = $this->customer($org);
        $this->post(route('sales.quotes.store'), [
            'customer_id' => $customer, 'valid_until' => now()->addDays(10)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '5', 'discount_percent' => '0']],
        ])->assertSessionHasNoErrors();
        $quoteId = DB::table('sales_quotes')->value('id');
        $this->post(route('sales.quotes.send', $quoteId))->assertSessionHasNoErrors();
        $this->post(route('sales.quotes.accept', $quoteId))->assertSessionHasNoErrors();

        Event::fake([OrderCreated::class]);
        $this->post(route('sales.orders.from-quote', $quoteId))->assertSessionHasNoErrors();
        $this->post(route('sales.orders.from-quote', $quoteId));
        $this->assertDatabaseCount('sales_orders', 1);
        Event::assertDispatchedTimes(OrderCreated::class, 1);
        $orderId = DB::table('sales_orders')->value('id');
        $this->assertNotNull($this->app->make(OrderQuery::class)->find($org, $orderId));

        $other = $this->organization();
        $this->loginWithPermissions($other, $permissions);
        $this->get(route('sales.orders.show', $orderId))->assertNotFound();
        $this->get(route('sales.deliveries.create', $orderId))->assertNotFound();

        $found = null;
        try {
            $found = $this->app->make(OrderQuery::class)->find($other, $orderId);
        } catch (Throwable $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertNull($found);
    }

    private function organization(): string
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');

        return $org;
    }

    private function customer(string $org): string
    {
        $id = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $id, 'organization_id' => $org, 'reference' => 'CLI-TEST',
            'name' => 'Papeterie fictive', 'kind' => 'company', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
