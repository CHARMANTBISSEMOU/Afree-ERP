<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_fact_payment_allocations', function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->uuid('payment_id');
            $table->uuid('allocation_id');
            $table->uuid('invoice_id');
            $table->bigInteger('amount');
            $table->primary(['organization_id', 'allocation_id'], 'reporting_payment_allocations_pk');
            $table->index(['organization_id', 'invoice_id'], 'reporting_payment_allocations_invoice_idx');
            $table->foreign(['organization_id', 'payment_id'], 'reporting_payment_allocations_payment_fk')
                ->references(['organization_id', 'payment_id'])->on('reporting_fact_payments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_fact_payment_allocations');
    }
};
