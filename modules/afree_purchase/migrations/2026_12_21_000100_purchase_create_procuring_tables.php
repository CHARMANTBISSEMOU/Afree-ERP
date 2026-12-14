<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_reorder_candidates', function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->uuid('warehouse_id');
            $table->uuid('product_id');
            $table->primary(['organization_id', 'warehouse_id', 'product_id'], 'purchase_reorder_candidate_pk');
        });

        Schema::create('purchase_quote_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('title', 150);
            $table->char('currency', 3);
            $table->json('suppliers');
            $table->json('lines');
            $table->json('offers');
            $table->uuid('selected_supplier_id')->nullable();
            $table->foreignUuid('purchase_order_id')->nullable()->unique()->constrained('purchase_orders');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_quote_requests');
        Schema::dropIfExists('purchase_reorder_candidates');
    }
};
