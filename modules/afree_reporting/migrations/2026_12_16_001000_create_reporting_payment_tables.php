<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_ingestion_traces', function (Blueprint $t): void {
            $t->uuid('organization_id');
            $t->uuid('event_id');
            $t->timestamp('processed_at');
            $t->primary(['organization_id', 'event_id']);
        });

        Schema::create('reporting_fact_payments', function (Blueprint $t): void {
            $t->id();
            $t->uuid('organization_id');
            $t->uuid('event_id');
            $t->uuid('payment_id');
            $t->bigInteger('amount');
            $t->char('currency', 3);
            $t->timestamp('occurred_at');
            $t->unique(['organization_id', 'event_id'], 'reporting_payments_event_unique');
            $t->index(['organization_id', 'occurred_at'], 'reporting_payments_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_fact_payments');
        Schema::dropIfExists('reporting_ingestion_traces');
    }
};
