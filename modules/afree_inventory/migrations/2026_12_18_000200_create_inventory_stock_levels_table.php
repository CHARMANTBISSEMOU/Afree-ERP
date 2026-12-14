<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_levels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->decimal('physical_qty', 15, 3)->default('0.000');
            $table->decimal('reserved_qty', 15, 3)->default('0.000');
            $table->decimal('alert_threshold', 15, 3)->nullable();
            $table->boolean('product_archived')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'product_id', 'warehouse_id'], 'inventory_stock_levels_org_prod_wh_unique');
            $table->index(['organization_id', 'warehouse_id']);
            $table->index(['organization_id', 'product_id']);
            $table->foreign(['organization_id', 'warehouse_id'], 'inventory_stock_levels_warehouse_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_warehouses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_levels');
    }
};
