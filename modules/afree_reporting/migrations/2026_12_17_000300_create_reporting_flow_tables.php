<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_fact_sales', function (Blueprint $t): void {
            $t->id();
            $t->uuid('organization_id');
            $t->uuid('event_id');
            $t->uuid('order_id');
            $t->bigInteger('amount');
            $t->char('currency', 3);
            $t->timestamp('occurred_at');
            $t->unique(['organization_id', 'event_id'], 'reporting_fact_sales_event_unique');
            $t->unique(['organization_id', 'order_id'], 'reporting_fact_sales_source_unique');
            $t->index(['organization_id', 'occurred_at'], 'reporting_fact_sales_period_index');
        });

        Schema::create('reporting_fact_invoices', function (Blueprint $t): void {
            $t->id();
            $t->uuid('organization_id');
            $t->uuid('event_id');
            $t->uuid('invoice_id');
            $t->bigInteger('amount');
            $t->char('currency', 3);
            $t->timestamp('occurred_at');
            $t->unique(['organization_id', 'event_id'], 'reporting_fact_invoices_event_unique');
            $t->unique(['organization_id', 'invoice_id'], 'reporting_fact_invoices_source_unique');
            $t->index(['organization_id', 'occurred_at'], 'reporting_fact_invoices_period_index');
        });

        Schema::create('reporting_fact_stock_movements', function (Blueprint $t): void {
            $t->id();
            $t->uuid('organization_id');
            $t->uuid('event_id');
            $t->uuid('movement_id');
            $t->uuid('item_id');
            $t->decimal('quantity', 15, 3);
            $t->timestamp('occurred_at');
            $t->unique(['organization_id', 'event_id'], 'reporting_fact_stock_movements_event_unique');
            $t->unique(['organization_id', 'movement_id'], 'reporting_fact_stock_movements_source_unique');
            $t->index(['organization_id', 'occurred_at'], 'reporting_fact_stock_movements_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_fact_sales');
        Schema::dropIfExists('reporting_fact_invoices');
        Schema::dropIfExists('reporting_fact_stock_movements');
    }
};
