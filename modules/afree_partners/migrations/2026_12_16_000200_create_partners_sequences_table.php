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
 */
return new class extends Migration
{
    public function up(): void
    {
        // Compteur des références lisibles (CLI-2027-0001) : une ligne par organisation, préfixe et année.
        Schema::create('partners_sequences', function (Blueprint $t): void {
            $t->uuid('organization_id');
            $t->string('prefix', 8);
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();
            $t->primary(['organization_id', 'prefix', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_sequences');
    }
};
