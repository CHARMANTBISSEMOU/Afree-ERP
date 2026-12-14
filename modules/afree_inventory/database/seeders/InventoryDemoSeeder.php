<?php

declare(strict_types=1);

namespace Afree\Inventory\Database\Seeders;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Database\Factories\StockLevelFactory;
use Illuminate\Support\Facades\DB;

final class InventoryDemoSeeder
{
    public function __construct(
        private readonly WarehouseService $warehouses,
        private readonly ProductQuery $products,
    ) {}

    public function run(string $organizationId): void
    {
        DB::transaction(function () use ($organizationId): void {
            $default = $this->warehouses->resolveDefault($organizationId);
            if ($default === null) {
                $default = $this->warehouses->create($organizationId, [
                    'code' => (string) config('inventory.default_warehouse.code', 'PRINCIPAL'),
                    'name' => (string) config('inventory.default_warehouse.name', 'Entrepôt principal'),
                    'location' => 'Magasin central (données fictives)',
                    'status' => 'active',
                    'is_default' => true,
                    'selection_priority' => 10,
                    'selection_notes' => 'Entrepôt principal par défaut',
                ]);
            }

            $catalogProducts = $this->products->searchActive($organizationId, '', 10);
            foreach ($catalogProducts as $product) {
                if (!$product->isStockable()) {
                    continue;
                }

                DB::table('inventory_stock_levels')->insertOrIgnore(
                    StockLevelFactory::sample($organizationId, $product->id, $default->id, [
                        'physical_qty' => '10.000',
                        'reserved_qty' => '0.000',
                        'alert_threshold' => '3.000',
                    ])
                );
            }
        }, 3);
    }
}
