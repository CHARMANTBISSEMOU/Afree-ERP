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
 *
 * Table des départements du module afree_hr. Structure plate : pas de département parent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (ADR 0001 : aucune FK hors du module).
            $t->uuid('organization_id');
            $t->string('name', 150);
            $t->text('description')->nullable();
            // Responsable du département : identifiant d'un utilisateur du socle, sans clé étrangère.
            $t->unsignedBigInteger('manager_user_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            // Suppression logique : autorisée pour les données de référence.
            $t->softDeletes();

            $t->index('organization_id', 'hr_departments_org_index');
        });

        // Nom unique par organisation, sans tenir compte de la casse, parmi les départements
        // non supprimés : « Ventes » et « ventes » sont le même nom, et un nom supprimé peut
        // être réutilisé. Cet index partiel s'écrit pareil sur SQLite et sur PostgreSQL.
        DB::statement(
            'CREATE UNIQUE INDEX hr_departments_org_name_unique '
            .'ON hr_departments (organization_id, lower(name)) WHERE deleted_at IS NULL'
        );

        // SQLite ne sait pas ajouter une contrainte après coup : la même règle (nom non vide)
        // est vérifiée dans le domaine et testée sur SQLite.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE hr_departments ADD CONSTRAINT hr_departments_name_check '
                .'CHECK (length(trim(name)) > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_departments');
    }
};