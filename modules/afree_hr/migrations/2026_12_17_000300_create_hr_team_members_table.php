<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Concepts POO / PHP utilisés :
 * - Classe anonyme (return new class extends Migration) : la migration est un objet sans nom, renvoyé par le fichier.
 * - up() crée et down() annule : une migration doit pouvoir être rejouée dans les deux sens.
 * - Fluent interface : $t->string(...)->nullable() enchaîne des appels qui décrivent la colonne.
 *
 * Table de liaison entre une équipe et ses membres, dans le module afree_hr.
 * Un utilisateur peut être membre de plusieurs équipes, mais une seule fois par équipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_team_members', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (ADR 0001 : aucune FK hors du module).
            $t->uuid('organization_id');
            // Équipe du membre : vérifiée dans le code, sans clé étrangère SQL.
            $t->uuid('team_id');
            // Membre : identifiant d'un utilisateur du socle, sans clé étrangère.
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->index('organization_id', 'hr_team_members_org_index');
            // Un utilisateur n'apparaît qu'une fois dans une même équipe.
            $t->unique(['team_id', 'user_id'], 'hr_team_members_team_user_unique');
            // Retrouver rapidement les équipes d'un utilisateur.
            $t->index('user_id', 'hr_team_members_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_team_members');
    }
};