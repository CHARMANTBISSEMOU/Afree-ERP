<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table minimale des factures clients utilisée pour les imputations, soldes et impayés.
 * Protégée par Schema::hasTable afin de cohabiter proprement lors de la fusion avec feat/m08/factures.
 * Aucune clé étrangère vers les tables des autres modules (afree_partners, afree_sales, base_organizations).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('billing_invoices')) {
            return;
        }

        Schema::create('billing_invoices', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('invoice_number', 40)->nullable();
            $t->uuid('customer_id');
            $t->string('customer_name', 190);
            $t->string('customer_reference', 40)->nullable();
            $t->uuid('order_id')->nullable();
            $t->string('source', 20)->default('manual');
            $t->char('currency', 3)->default('XAF');
            $t->string('status', 24)->default('draft');
            $t->bigInteger('subtotal_amount')->default(0);
            $t->bigInteger('tax_amount')->default(0);
            $t->bigInteger('total_amount')->default(0);
            $t->bigInteger('paid_amount')->default(0);
            $t->bigInteger('credit_note_amount')->default(0);
            $t->bigInteger('balance_amount')->default(0);
            $t->timestamp('issued_at')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();

            $t->unique(['organization_id', 'invoice_number'], 'billing_invoices_org_number_unique');
            $t->index(['organization_id', 'customer_id'], 'billing_invoices_org_customer_idx');
            $t->index(['organization_id', 'status'], 'billing_invoices_org_status_idx');
            $t->index(['organization_id', 'due_date'], 'billing_invoices_org_due_date_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_total_non_neg CHECK (total_amount >= 0)');
            DB::statement('ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_paid_non_neg CHECK (paid_amount >= 0)');
            DB::statement('ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_credit_non_neg CHECK (credit_note_amount >= 0)');
            DB::statement('ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_balance_non_neg CHECK (balance_amount >= 0)');
            DB::statement('ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_paid_lte_total CHECK (paid_amount <= total_amount)');
            DB::statement("ALTER TABLE billing_invoices ADD CONSTRAINT billing_invoices_status_check CHECK (status IN ('draft','issued','partially_paid','paid','cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoices');
    }
};
