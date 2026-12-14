<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InventoryMovementIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_real_movement_is_counted_once_only_when_modules_are_active(): void
    {
        if (! class_exists(StockMovementRecorded::class)) {
            $this->markTestSkipped('Stocks absent.');
        }

        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => $org]);

        event($this->movement($org));
        $this->assertDatabaseCount('reporting_fact_stock_movements', 0);

        foreach (['afree_reports', 'afree_inventory'] as $module) {
            DB::table('base_module_installations')->insert([
                'organization_id' => $org, 'module_id' => $module, 'state' => 'active', 'manifest' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $event = $this->movement($org);
        event($event);
        event($event);

        $this->assertDatabaseCount('reporting_fact_stock_movements', 1);
        $this->assertDatabaseHas('reporting_fact_stock_movements', [
            'movement_id' => $event->movementId, 'item_id' => $event->productId, 'movement_type' => 'issue',
        ]);
    }

    private function movement(string $org): StockMovementRecorded
    {
        return new StockMovementRecorded(
            $org, (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), 'issue', '2.000', null,
        );
    }
}
