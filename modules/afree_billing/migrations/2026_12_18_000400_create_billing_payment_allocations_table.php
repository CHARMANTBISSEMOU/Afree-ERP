<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_allocations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('payment_id');
            $t->uuid('invoice_id');
            $t->bigInteger('amount');
            $t->unsignedBigInteger('allocated_by')->nullable();
            $t->timestamp('allocated_at');
            $t->timestamps();

            $t->foreign('payment_id', 'billing_allocations_payment_fk')
                ->references('id')
                ->on('billing_payments')
                ->cascadeOnDelete();

            $t->foreign('invoice_id', 'billing_allocations_invoice_fk')
                ->references('id')
                ->on('billing_invoices')
                ->restrictOnDelete();

            $t->unique(['organization_id', 'payment_id', 'invoice_id'], 'billing_allocations_org_payment_invoice_unique');
            $t->index(['organization_id', 'invoice_id'], 'billing_allocations_org_invoice_idx');
            $t->index(['organization_id', 'payment_id'], 'billing_allocations_org_payment_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE billing_payment_allocations ADD CONSTRAINT billing_allocations_amount_pos CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payment_allocations');
    }
};
