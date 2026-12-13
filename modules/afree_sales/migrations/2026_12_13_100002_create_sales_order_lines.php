<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales_order_lines', function (Blueprint $t): void {
            $this->identity($t);
            $t->uuid('order_id');
            $t->uuid('quote_line_id')->nullable();
            $t->unsignedInteger('position');
            $t->uuid('product_id');
            $t->string('sku', 80);
            $t->string('label', 160);
            $t->string('type', 16);
            $t->string('unit_code', 16);
            $t->decimal('quantity', 12, 3);
            $t->decimal('delivered_quantity', 12, 3)->default(0);
            $t->decimal('unit_price', 12, 2);
            $t->decimal('discount_rate', 6, 3)->default(0);
            $t->decimal('tax_rate', 6, 3)->default(0);
            $t->decimal('line_total_excl_tax', 12, 2);
            $t->decimal('line_tax', 12, 2);
            $t->decimal('line_total_incl_tax', 12, 2);
            $t->string('reservation_reference', 120)->nullable();
            $t->unique(['organization_id','order_id','position']);
            $t->index(['organization_id','product_id']);
            $t->foreign(['organization_id','order_id'])
                ->references(['organization_id','id'])->on('sales_orders');
            $t->foreign(['organization_id','quote_line_id'])
                ->references(['organization_id','id'])->on('sales_quote_lines');
        });
    }

    private function identity(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id');
        $t->timestamps();
        $t->unique(['organization_id','id']);
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_lines');
    }
};
