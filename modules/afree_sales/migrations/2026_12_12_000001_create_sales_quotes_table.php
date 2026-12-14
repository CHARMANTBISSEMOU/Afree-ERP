<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('number', 50);
            $table->uuid('customer_id');              // identifiant prévalidé par contrat, sans FK vers partners_
            $table->string('customer_name', 255);     // instantané pour l'historique (client archivé)
            $table->string('customer_reference', 50)->nullable();
            $table->string('customer_tax_id', 50)->nullable();
            $table->json('billing_address_snapshot')->nullable();
            $table->unsignedSmallInteger('payment_term_days')->nullable();
            $table->date('issued_on');
            $table->date('valid_until');
            $table->string('status', 20)->default('draft');
            $table->char('currency', 3);
            $table->decimal('subtotal', 18, 4)->default(0);   // HT
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('total', 18, 4)->default(0);      // TTC
            $table->text('notes')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'id']);        // cible des clés étrangères composites (commandes)
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'customer_id']);
            $table->index(['organization_id', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quotes');
    }
};
