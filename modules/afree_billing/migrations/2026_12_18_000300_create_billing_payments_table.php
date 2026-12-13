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
        Schema::create('billing_payments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('customer_id');
            $t->string('customer_name', 190);
            $t->string('customer_reference', 40)->nullable();
            $t->uuid('payment_method_id')->nullable();
            $t->string('method_code', 32);
            $t->date('payment_date');
            $t->bigInteger('amount');
            $t->bigInteger('allocated_amount')->default(0);
            $t->bigInteger('unallocated_amount');
            $t->char('currency', 3)->default('XAF');
            $t->string('reference', 120)->nullable();
            $t->string('idempotency_key', 120);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->timestamps();

            $t->foreign('payment_method_id', 'billing_payments_method_fk')
                ->references('id')
                ->on('billing_payment_methods')
                ->nullOnDelete();

            $t->unique(['organization_id', 'idempotency_key'], 'billing_payments_org_idempotency_unique');
            $t->index(['organization_id', 'customer_id'], 'billing_payments_org_customer_idx');
            $t->index(['organization_id', 'payment_date'], 'billing_payments_org_date_idx');
            $t->index(['organization_id', 'method_code'], 'billing_payments_org_method_idx');
            $t->index(['organization_id', 'unallocated_amount'], 'billing_payments_org_unallocated_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_amount_pos CHECK (amount > 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_allocated_non_neg CHECK (allocated_amount >= 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_unallocated_non_neg CHECK (unallocated_amount >= 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_balance_sum CHECK (allocated_amount + unallocated_amount = amount)');
            DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_method_check CHECK (method_code IN ('cash','bank_transfer','check','mobile_money'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payments');
    }
};
