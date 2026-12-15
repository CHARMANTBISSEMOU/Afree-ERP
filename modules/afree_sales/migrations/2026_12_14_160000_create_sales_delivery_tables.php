<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales_delivery_notes', function (Blueprint $t): void {
            $this->identity($t);

            $t->uuid('order_id');
            $t->uuid('customer_id');
            $t->string('delivery_number', 60);
            $t->timestamp('delivered_at');
            $t->text('notes')->nullable();

            $t->unique(['organization_id', 'delivery_number']);
            $t->index(['organization_id', 'order_id', 'delivered_at']);
        });

        Schema::create('sales_delivery_lines', function (Blueprint $t): void {
            $this->identity($t);

            $t->uuid('delivery_note_id');
            $t->uuid('order_line_id');
            $t->uuid('product_id')->nullable();

            $t->string('type', 16);
            $t->string('sku', 80);
            $t->string('label', 160);
            $t->string('unit', 32);
            $t->decimal('quantity', 18, 4);

            $t->string('reservation_reference', 120)->nullable();
            $t->string('stock_movement_reference', 120)->nullable();

            $t->unique([
                'organization_id',
                'delivery_note_id',
                'order_line_id',
            ]);

            $t->index(['organization_id', 'order_line_id']);

            $t->foreign(['organization_id', 'delivery_note_id'])
                ->references(['organization_id', 'id'])
                ->on('sales_delivery_notes')
                ->cascadeOnDelete();
        });
    }

    private function identity(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id');
        $t->timestamps();
        $t->unique(['organization_id', 'id']);
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_delivery_lines');
        Schema::dropIfExists('sales_delivery_notes');
    }
};
