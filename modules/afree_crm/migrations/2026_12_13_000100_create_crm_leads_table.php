<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_leads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('name', 190);
            $table->string('contact_name', 190)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp_phone', 40)->nullable();
            $table->text('need')->nullable();
            $table->string('source', 120)->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->string('status', 20)->default('new');
            // Référence future vers Partenaires, sans clé étrangère ni copie de sa fiche.
            $table->uuid('converted_partner_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'crm_leads_org_status_index');
            $table->index(['organization_id', 'name'], 'crm_leads_org_name_index');
            $table->index(['organization_id', 'owner_user_id'], 'crm_leads_org_owner_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE crm_leads ADD CONSTRAINT crm_leads_status_check CHECK (status IN ('new', 'contacted', 'qualified', 'disqualified', 'converted'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_leads');
    }
};
