<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_credit_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('invoice_id');
            $table->string('number');
            $table->date('issued_on');
            $table->string('reason');
            $table->unsignedBigInteger('amount'); // unités mineures entières
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('invoice_id')->references('id')->on('billing_invoices');
            $table->index('organization_id');
            $table->unique(['organization_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_credit_notes');
    }
};
