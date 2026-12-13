<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_overdue_notifications');
    }
};
