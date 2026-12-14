<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_opportunities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('lead_id');
            $table->string('title', 190);
            $table->string('stage', 20)->default('new');
            $table->string('next_action', 190)->nullable();
            $table->date('next_action_on')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            // null tant que l'opportunité est ouverte, puis « won » ou « lost ».
            $table->string('result', 10)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'lead_id'], 'crm_opportunities_org_lead_index');
            $table->index(['organization_id', 'result', 'stage'], 'crm_opportunities_org_state_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_opportunities');
    }
};
