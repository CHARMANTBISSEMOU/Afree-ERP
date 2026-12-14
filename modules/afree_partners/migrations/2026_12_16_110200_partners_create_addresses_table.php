<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crée la table des adresses d'un partenaire (tâche B3, issue #89).
 *
 * Concepts POO / PHP utilisés :
 * - Index unique partiel (partner_id, type) WHERE is_default = true AND deleted_at IS NULL :
 *   garantit une seule adresse par défaut par type (facturation ou livraison) pour chaque partenaire.
 * - Contraintes CHECK ajoutées sur PostgreSQL ; règles équivalentes vérifiées dans le domaine pour SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_addresses', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('partner_id');
            $t->string('type', 16)->default('billing');
            $t->string('line1', 190);
            $t->string('line2', 190)->nullable();
            $t->string('city', 120);
            $t->string('region', 120)->nullable();
            $t->string('postal_code', 20)->nullable();
            $t->char('country', 2);
            $t->boolean('is_default')->default(false);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->foreign('partner_id', 'partners_addresses_partner_fk')
                ->references('id')
                ->on('partners_partners')
                ->onDelete('cascade');

            $t->index(['organization_id', 'partner_id'], 'partners_addresses_org_partner_index');
            $t->index(['organization_id', 'partner_id', 'type'], 'partners_addresses_org_partner_type_index');
        });

        DB::statement('CREATE UNIQUE INDEX partners_addresses_one_default_per_type_unique ON partners_addresses (partner_id, type) WHERE is_default = true AND deleted_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE partners_addresses ADD CONSTRAINT partners_addresses_type_check CHECK (type IN ('billing', 'shipping'))");
            DB::statement('ALTER TABLE partners_addresses ADD CONSTRAINT partners_addresses_country_check CHECK (char_length(country) = 2)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_addresses');
    }
};
