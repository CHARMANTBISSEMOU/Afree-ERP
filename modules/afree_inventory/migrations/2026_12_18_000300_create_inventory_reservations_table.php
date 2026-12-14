<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->string('source_reference', 120);
            $table->decimal('quantity', 15, 3);
            $table->string('status', 16)->default('reserved');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['organization_id', 'product_id', 'warehouse_id', 'status']);
            $table->index(['organization_id', 'source_reference']);
            $table->foreign(['organization_id', 'warehouse_id'], 'inventory_reservations_warehouse_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_warehouses');
            $table->foreign(['organization_id', 'product_id', 'warehouse_id'], 'inventory_reservations_level_fk')
                ->references(['organization_id', 'product_id', 'warehouse_id'])
                ->on('inventory_stock_levels');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_stock_levels ADD CONSTRAINT inventory_stock_levels_physical_nonnegative CHECK (physical_qty >= 0)');
            DB::statement('ALTER TABLE inventory_stock_levels ADD CONSTRAINT inventory_stock_levels_reserved_nonnegative CHECK (reserved_qty >= 0)');
            DB::statement('ALTER TABLE inventory_stock_levels ADD CONSTRAINT inventory_stock_levels_reserved_within_physical CHECK (reserved_qty <= physical_qty)');
            DB::statement("ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_quantity_positive CHECK (quantity > 0)");
            DB::statement("ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_status_valid CHECK (status IN ('reserved','released','committed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_stock_levels DROP CONSTRAINT IF EXISTS inventory_stock_levels_physical_nonnegative');
            DB::statement('ALTER TABLE inventory_stock_levels DROP CONSTRAINT IF EXISTS inventory_stock_levels_reserved_nonnegative');
            DB::statement('ALTER TABLE inventory_stock_levels DROP CONSTRAINT IF EXISTS inventory_stock_levels_reserved_within_physical');
        }
    }
};
