<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_credit_note_sequences', function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('next_number')->default(1);
            $table->primary(['organization_id', 'year'], 'billing_credit_note_sequences_pk');
        });

        Schema::create('billing_credit_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('invoice_id');
            $table->string('number', 40);
            $table->string('status', 20)->default('issued');
            $table->text('reason');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->string('idempotency_key', 120);
            $table->timestamp('issued_at');
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestamps();

            $table->foreign('invoice_id', 'billing_credit_notes_invoice_fk')
                ->references('id')->on('billing_invoices')->restrictOnDelete();
            $table->unique(['organization_id', 'number'], 'billing_credit_notes_org_number_unique');
            $table->unique(['organization_id', 'idempotency_key'], 'billing_credit_notes_org_idempotency_unique');
            $table->index(['organization_id', 'invoice_id'], 'billing_credit_notes_org_invoice_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_credit_notes');
        Schema::dropIfExists('billing_credit_note_sequences');
    }
};
