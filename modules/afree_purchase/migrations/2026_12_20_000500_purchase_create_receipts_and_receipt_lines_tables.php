<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('purchase_order_id');
            $table->string('reference', 32);
            $table->uuid('warehouse_id');
            $table->string('idempotency_key', 128);
            $table->string('status', 32)->default('validated');
            $table->timestampTz('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampsTz();

            $table->foreign('purchase_order_id')
                ->references('id')
                ->on('purchase_orders')
                ->onDelete('restrict');

            $table->unique(['organization_id', 'reference']);
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'purchase_order_id']);
            $table->index(['organization_id', 'warehouse_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_status_chk CHECK (status IN ('draft', 'validated', 'cancelled'))"
            );
        }

        Schema::create('purchase_receipt_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('purchase_receipt_id');
            $table->uuid('purchase_order_line_id');
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->string('unit_code', 32);
            $table->decimal('quantity', 14, 3);
            $table->string('receipt_line_reference', 128);
            $table->string('stock_movement_reference', 128)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('purchase_receipt_id')
                ->references('id')
                ->on('purchase_receipts')
                ->onDelete('cascade');

            $table->foreign('purchase_order_line_id')
                ->references('id')
                ->on('purchase_order_lines')
                ->onDelete('restrict');

            $table->unique(['organization_id', 'receipt_line_reference']);
            $table->index(['organization_id', 'purchase_receipt_id']);
            $table->index(['organization_id', 'purchase_order_line_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE purchase_receipt_lines ADD CONSTRAINT purchase_receipt_lines_qty_chk CHECK (quantity > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_lines');
        Schema::dropIfExists('purchase_receipts');
    }
};
