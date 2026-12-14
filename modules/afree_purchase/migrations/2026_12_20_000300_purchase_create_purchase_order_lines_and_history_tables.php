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
        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('purchase_order_id');
            $table->unsignedInteger('line_number')->default(1);
            $table->uuid('product_id');
            $table->string('product_sku_snapshot', 64);
            $table->string('product_name_snapshot', 200);
            $table->string('unit_code', 32);
            $table->decimal('ordered_qty', 14, 3);
            $table->decimal('received_qty', 14, 3)->default('0.000');
            $table->decimal('remaining_qty', 14, 3);
            $table->decimal('negotiated_unit_price', 14, 2);
            $table->decimal('tax_rate', 7, 4)->default('0.0000');
            $table->decimal('line_total_excl_tax', 14, 2);
            $table->decimal('line_total_incl_tax', 14, 2);
            $table->timestampsTz();

            $table->foreign('purchase_order_id')
                ->references('id')
                ->on('purchase_orders')
                ->onDelete('cascade');

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'purchase_order_id']);
            $table->index(['organization_id', 'product_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_order_lines_qty_price_chk CHECK (ordered_qty > 0 AND received_qty >= 0 AND remaining_qty >= 0 AND received_qty <= ordered_qty AND negotiated_unit_price >= 0 AND line_total_excl_tax >= 0 AND line_total_incl_tax >= 0)'
            );
        }

        Schema::create('purchase_order_status_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('purchase_order_id');
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('purchase_order_id')
                ->references('id')
                ->on('purchase_orders')
                ->onDelete('cascade');

            $table->index(['organization_id', 'purchase_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_status_history');
        Schema::dropIfExists('purchase_order_lines');
    }
};
