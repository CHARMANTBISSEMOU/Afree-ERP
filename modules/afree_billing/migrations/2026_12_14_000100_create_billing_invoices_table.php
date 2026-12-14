<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('order_id');
            $table->uuid('customer_id');
            $table->string('source', 24);
            $table->string('number', 100);
            $table->string('order_number', 100);
            $table->string('status', 24);
            $table->string('customer_name', 190);
            $table->string('customer_tax_id', 100)->nullable();
            $table->json('billing_address')->nullable();
            $table->string('currency', 3);
            $table->string('subtotal_amount', 24);
            $table->string('tax_amount', 24);
            $table->string('total_amount', 24);
            $table->json('lines');
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'order_id']);
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoices');
    }
};
