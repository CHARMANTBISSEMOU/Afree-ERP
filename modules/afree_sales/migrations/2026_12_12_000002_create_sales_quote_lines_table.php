<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_quote_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('quote_id');
            $table->unsignedInteger('position');
            $table->uuid('product_id');                       // référence article, sans FK vers catalog_
            $table->string('sku_snapshot', 100);
            $table->string('label_snapshot', 255);
            $table->string('type_snapshot', 20);              // stockable | service
            $table->string('unit_snapshot', 20);
            $table->decimal('unit_price_snapshot', 18, 4);
            $table->decimal('tax_rate_snapshot', 7, 4);       // en %
            $table->decimal('quantity', 18, 3);
            $table->decimal('discount_percent', 7, 4)->default(0);
            $table->decimal('line_subtotal', 18, 4);          // HT de ligne
            $table->decimal('line_tax', 18, 4);
            $table->decimal('line_total', 18, 4);             // TTC de ligne
            $table->timestamps();

            $table->foreign(['organization_id', 'quote_id'])->references(['organization_id', 'id'])->on('sales_quotes')->cascadeOnDelete();
            $table->index(['organization_id', 'quote_id']);
            $table->unique(['organization_id', 'id']);        // cible des clés étrangères composites (commandes)
            $table->unique(['quote_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_lines');
    }
};
