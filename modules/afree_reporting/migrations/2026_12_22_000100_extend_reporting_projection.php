<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporting_fact_sales', function (Blueprint $table): void {
            $table->string('order_reference', 100)->nullable();
            $table->string('customer_label', 190)->nullable();
        });
        Schema::table('reporting_fact_invoices', function (Blueprint $table): void {
            $table->string('invoice_number', 100)->nullable();
            $table->date('issued_on')->nullable();
            $table->index(['organization_id', 'currency', 'issued_on'], 'reporting_invoice_issue_idx');
        });
        Schema::create('reporting_fact_credits', function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->uuid('credit_note_id');
            $table->uuid('invoice_id');
            $table->char('currency', 3);
            $table->bigInteger('amount');
            $table->timestamp('occurred_at');
            $table->primary(['organization_id', 'credit_note_id'], 'reporting_credit_source_pk');
            $table->index(['organization_id', 'invoice_id', 'currency'], 'reporting_credit_invoice_idx');
        });
        Schema::create('reporting_overdue_candidates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('organization_id');
            $table->uuid('invoice_id');
            $table->string('invoice_number', 100);
            $table->date('due_on');
            $table->bigInteger('observed_balance');
            $table->char('currency', 3);
            $table->timestamp('raised_at')->nullable();
            $table->unique(['organization_id', 'invoice_id'], 'reporting_due_invoice_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_overdue_candidates');
        Schema::dropIfExists('reporting_fact_credits');
        Schema::table('reporting_fact_invoices', function (Blueprint $table): void {
            $table->dropIndex('reporting_invoice_issue_idx');
            $table->dropColumn(['invoice_number', 'issued_on']);
        });
        Schema::table('reporting_fact_sales', fn (Blueprint $table) => $table->dropColumn(['order_reference', 'customer_label']));
    }
};
