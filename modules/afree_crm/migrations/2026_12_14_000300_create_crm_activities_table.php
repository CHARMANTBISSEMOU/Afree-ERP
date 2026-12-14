<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('opportunity_id');
            $table->string('type', 20);
            $table->text('content');
            $table->dateTime('occurred_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'opportunity_id', 'occurred_at'], 'crm_activities_org_history_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activities');
    }
};
