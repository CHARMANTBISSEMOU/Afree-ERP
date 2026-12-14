<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales_stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('organization_id')->constrained('base_organizations')->cascadeOnDelete();
            $table->string('order_ref', 80);
            $table->string('line_ref', 80);
            $table->string('product_ref', 80);
            $table->string('reservation_ref', 120);
            $table->decimal('quantity', 14, 3);
            $table->string('status', 24)->default('reserved');
            $table->timestamps();

            $table->unique(['organization_id', 'order_ref', 'line_ref'], 'sales_res_org_order_line_uq');
            $table->index(['organization_id', 'reservation_ref'], 'sales_res_org_ref_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_stock_reservations');
    }
};
