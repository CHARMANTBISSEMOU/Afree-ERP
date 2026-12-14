<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crée la table des contacts d'un partenaire (tâche B2, issue #88).
 *
 * Concepts POO / PHP utilisés :
 * - Migration réversible (up / down) : la suppression complète de la table annule proprement la création.
 * - Index unique partiel : garantit au niveau base de données qu'un partenaire actif n'a qu'un seul contact principal.
 * - Clé étrangère interne uniquement : référence partners_partners dans le même module avec ON DELETE CASCADE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_contacts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('partner_id');
            $t->string('full_name', 190);
            $t->string('job_title', 120)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('phone', 40)->nullable();
            $t->boolean('is_primary')->default(false);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->foreign('partner_id', 'partners_contacts_partner_fk')
                ->references('id')
                ->on('partners_partners')
                ->onDelete('cascade');

            $t->index(['organization_id', 'partner_id'], 'partners_contacts_org_partner_index');
            $t->index(['organization_id', 'deleted_at'], 'partners_contacts_org_deleted_index');
        });

        // Index unique partiel compatible SQLite et PostgreSQL : un seul contact principal actif par tiers.
        DB::statement('CREATE UNIQUE INDEX partners_contacts_one_primary_unique ON partners_contacts (partner_id) WHERE is_primary = true AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_contacts');
    }
};
