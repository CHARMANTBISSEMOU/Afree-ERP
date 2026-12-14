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
 * Table des équipes du module afree_hr. Une équipe appartient toujours à un département.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_teams', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (ADR 0001 : aucune FK hors du module).
            $t->uuid('organization_id');
            // Département de l'équipe : vérifié dans le code, sans clé étrangère SQL.
            $t->uuid('department_id');
            $t->string('name', 150);
            $t->text('description')->nullable();
            // Chef d'équipe : identifiant d'un utilisateur du socle, sans clé étrangère.
            $t->unsignedBigInteger('lead_user_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->index('organization_id', 'hr_teams_org_index');
            $t->index('department_id', 'hr_teams_department_index');
        });

        // Nom unique par département, sans tenir compte de la casse : « Support » peut exister
        // dans deux départements différents, mais pas deux fois dans le même.
        DB::statement(
            'CREATE UNIQUE INDEX hr_teams_dept_name_unique '
            .'ON hr_teams (organization_id, department_id, lower(name))'
        );

        // SQLite ne sait pas ajouter une contrainte après coup : la même règle (nom non vide)
        // est vérifiée dans le domaine et testée sur SQLite.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE hr_teams ADD CONSTRAINT hr_teams_name_check '
                .'CHECK (length(trim(name)) > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_teams');
    }
};