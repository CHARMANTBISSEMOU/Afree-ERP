<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables des paiements clients, moyens de règlement manuels, imputations et relances d'impayés.
 * Aucune clé étrangère vers les tables des autres modules (afree_partners, afree_sales, base_*).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_methods', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('code', 32);
            $t->string('label', 100);
            $t->boolean('active')->default(true);
            $t->boolean('requires_reference')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(10);
            $t->timestamps();

            $t->unique(['organization_id', 'code'], 'billing_payment_methods_org_code_unique');
            $t->index(['organization_id', 'active'], 'billing_payment_methods_org_active_idx');
        });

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

        Schema::create('billing_overdue_notifications', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('invoice_id');
            $t->uuid('event_id');
            $t->date('due_date');
            $t->bigInteger('balance_amount');
            $t->timestamp('notified_at');

            $t->foreign('invoice_id', 'billing_overdue_invoice_fk')
                ->references('id')
                ->on('billing_invoices')
                ->cascadeOnDelete();

            $t->unique(['organization_id', 'invoice_id'], 'billing_overdue_org_invoice_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_amount_pos CHECK (amount > 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_allocated_non_neg CHECK (allocated_amount >= 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_unallocated_non_neg CHECK (unallocated_amount >= 0)');
            DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_balance_sum CHECK (allocated_amount + unallocated_amount = amount)');
            DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_method_check CHECK (method_code IN ('cash','bank_transfer','check','mobile_money'))");
            DB::statement('ALTER TABLE billing_payment_allocations ADD CONSTRAINT billing_allocations_amount_pos CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_overdue_notifications');
        Schema::dropIfExists('billing_payment_allocations');
        Schema::dropIfExists('billing_payments');
        Schema::dropIfExists('billing_payment_methods');
    }
};
