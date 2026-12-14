<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trace de la conversion d'un prospect en client : quand et par qui.
 * La fiche client reste dans Partenaires ; crm_leads ne garde que sa référence (converted_partner_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->timestamp('converted_at')->nullable();
            $table->unsignedBigInteger('converted_by')->nullable();
            $table->index(['organization_id', 'converted_partner_id'], 'crm_leads_org_partner_index');
        });
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropIndex('crm_leads_org_partner_index');
            $table->dropColumn(['converted_at', 'converted_by']);
        });
    }
};
