<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Concepts POO / PHP utilisés :
 * - Classe anonyme (return new class extends Migration) : la migration est un objet sans nom, renvoyé par le fichier.
 * - up() crée et down() annule : une migration doit pouvoir être rejouée dans les deux sens.
 * - Fluent interface : $t->string(...)->nullable() enchaîne des appels qui décrivent la colonne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_partners', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (ADR 0001 : aucune FK hors du module).
            $t->uuid('organization_id');
            $t->string('reference', 20);
            $t->string('kind', 12)->default('company');
            $t->string('name', 190);
            $t->string('trade_name', 190)->nullable();
            $t->boolean('is_customer')->default(false);
            $t->boolean('is_supplier')->default(false);
            $t->string('tax_id', 50)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('website', 190)->nullable();
            // Clés étrangères internes ajoutées par M2-B (tâche B4) quand ses tables existent.
            $t->uuid('category_id')->nullable();
            $t->uuid('payment_term_id')->nullable();
            $t->unsignedBigInteger('sales_rep_user_id')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 12)->default('active');
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->unique(['organization_id', 'reference'], 'partners_partners_org_reference_unique');
            // Un identifiant fiscal vide est stocké NULL : plusieurs NULL restent permis.
            $t->unique(['organization_id', 'tax_id'], 'partners_partners_org_tax_id_unique');
            $t->index(['organization_id', 'status'], 'partners_partners_org_status_index');
            $t->index(['organization_id', 'name'], 'partners_partners_org_name_index');
        });

        // SQLite ne sait pas ajouter une contrainte après coup : la même règle est vérifiée
        // dans le domaine (PartnerRules) et testée sur SQLite.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE partners_partners ADD CONSTRAINT partners_partners_role_check CHECK (is_customer OR is_supplier)');
            DB::statement("ALTER TABLE partners_partners ADD CONSTRAINT partners_partners_kind_check CHECK (kind IN ('company', 'individual'))");
            DB::statement("ALTER TABLE partners_partners ADD CONSTRAINT partners_partners_status_check CHECK (status IN ('active', 'archived'))");
            DB::statement("ALTER TABLE partners_partners ADD CONSTRAINT partners_partners_archived_check CHECK ((status = 'archived') = (archived_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_partners');
    }
};
