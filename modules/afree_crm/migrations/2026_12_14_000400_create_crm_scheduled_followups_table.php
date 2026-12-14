<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_scheduled_followups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('lead_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('recipient_email', 255);
            $table->string('subject', 190);
            $table->text('body');
            // Heure d'échéance stockée en UTC ; affichée dans le fuseau de l'utilisateur.
            $table->timestamp('scheduled_at');
            // États : scheduled, processing, sent, cancelled, failed.
            $table->string('status', 20)->default('scheduled');
            $table->string('send_key', 100);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->text('last_error')->nullable();
            $table->string('transport_reference', 190)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'send_key'], 'crm_followups_org_send_key_unique');
            $table->index(['organization_id', 'status', 'scheduled_at'], 'crm_followups_org_due_index');
            $table->index(['organization_id', 'lead_id'], 'crm_followups_org_lead_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_scheduled_followups');
    }
};
