<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoices', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('customer_id');
            $t->uuid('order_id')->nullable();
            $t->string('source', 10); // manual ou order
            $t->string('number', 40)->nullable(); // donné à l'émission
            $t->string('status', 20)->default('draft');
            $t->string('customer_name', 190)->nullable();
            $t->string('customer_tax_id', 50)->nullable();
            $t->text('customer_address')->nullable();
            $t->char('currency', 3);
            $t->date('issue_date')->nullable();
            $t->date('due_date')->nullable();
            $t->unsignedBigInteger('subtotal_amount')->default(0);
            $t->unsignedBigInteger('tax_amount')->default(0);
            $t->unsignedBigInteger('total_amount')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();

            $t->unique(['organization_id', 'number']);
            $t->unique(['organization_id', 'order_id']); // une commande = une facture
            $t->index(['organization_id', 'status']);
            $t->index(['organization_id', 'customer_id']);
        });

        Schema::create('billing_invoice_lines', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $t->unsignedInteger('position');
            $t->string('reference', 60)->nullable();
            $t->string('label', 190);
            $t->decimal('quantity', 14, 3);
            $t->unsignedBigInteger('unit_price');
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->decimal('tax_rate', 6, 3)->default(0); // en %, ex. 19.250
            $t->unsignedBigInteger('tax_amount')->default(0);
            $t->unsignedBigInteger('total_amount');
            $t->timestamps();

            $t->unique(['invoice_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoice_lines');
        Schema::dropIfExists('billing_invoices');
    }
};