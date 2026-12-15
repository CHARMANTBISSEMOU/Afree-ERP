<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MovementTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    public function test_movement_endpoint_applies_stock_atomically_with_replays_and_permission_checks(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create', 'inventory.warehouse.manage']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $warehouse = static function (string $org, string $code): string {
            $id = (string) Str::uuid();
            DB::table('inventory_warehouses')->insert([
                'id' => $id, 'organization_id' => $org, 'code' => $code, 'name' => $code, 'status' => 'active',
            ]);

            return $id;
        };
        $first = $warehouse($org, 'A');
        $second = $warehouse($org, 'B');
        $foreign = $warehouse($this->createOrganization(), 'C');
        $url = '/api/v1/inventory/movements';
        $post = fn (string $key, array $data) => $this->postJson($url, $data + [
            'product_id' => $product, 'warehouse_id' => $first, 'reason' => 'Recette',
        ], ['Idempotency-Key' => $key]);
        $balance = fn (string $id): float => (float) DB::table('inventory_stock_levels')
            ->where('organization_id', $org)->where('product_id', $product)->where('warehouse_id', $id)->value('physical_qty');

        $receipt = $post('receipt', ['type' => 'receipt', 'quantity' => '10'])->assertCreated()->json('data.id');
        $post('receipt', ['type' => 'receipt', 'quantity' => '10'])->assertCreated()->assertJsonPath('data.id', $receipt);
        $post('receipt', ['type' => 'receipt', 'quantity' => '11'])->assertConflict();
        $post('fraction', ['type' => 'receipt', 'quantity' => '1.5'])->assertUnprocessable();
        $this->assertSame(10.0, $balance($first));

        DB::table('inventory_stock_levels')->where('product_id', $product)->where('warehouse_id', $first)->update(['reserved_qty' => 4]);
        $post('excess', ['type' => 'issue', 'quantity' => '7'])->assertConflict();
        $post('wrong-org', ['type' => 'transfer', 'quantity' => '1', 'to_warehouse_id' => $foreign])->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame(10.0, $balance($first));

        $post('issue', ['type' => 'issue', 'quantity' => '2'])->assertCreated();
        $transfer = ['type' => 'transfer', 'quantity' => '2', 'to_warehouse_id' => $second];
        $this->putJson('/api/v1/inventory/stock/threshold', [
            'product_id' => $product, 'warehouse_id' => $first, 'alert_threshold' => '2',
        ])->assertOk();
        $events = [];
        Event::listen(StockLevelLow::class, static function (StockLevelLow $event) use (&$events): void {
            $events[] = $event;
        });

        DB::beginTransaction();
        $post('rolled-back', $transfer)->assertCreated();
        $this->assertSame([], $events);
        DB::rollBack();
        $this->assertSame([], $events);
        $this->assertSame(8.0, $balance($first));

        DB::beginTransaction();
        $moved = $post('transfer', $transfer)->assertCreated()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame([], $events);
        DB::commit();
        $this->assertCount(1, $events);
        $this->assertSame($first, $events[0]->warehouseId);
        $this->assertSame('2.000', $events[0]->availableQuantity);
        $this->assertSame('2.000', $events[0]->alertThreshold);
        $post('transfer', $transfer)->assertCreated()->assertJsonPath('data.0.id', $moved[0]['id']);
        $this->assertCount(1, $events);
        $this->assertSame(6.0, $balance($first));
        $this->assertSame(2.0, $balance($second));

        $below = ['type' => 'issue', 'quantity' => '1'];
        $post('below', $below)->assertCreated();
        $this->assertSame(5.0, $balance($first));
        $this->assertCount(2, $events);
        $this->assertSame('1.000', $events[1]->availableQuantity);
        $post('below', $below)->assertCreated();
        $this->assertCount(2, $events);
        $this->assertDatabaseCount('inventory_movements', 5);
        $this->getJson($url.'?warehouse_id='.$second)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'?from=incorrect')->assertUnprocessable();

        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->getJson($url)->assertOk();
        $post('denied', ['type' => 'issue', 'quantity' => '1'])->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 5);
    }
}
