<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table des définitions de rapports prédéfinis (cahier des charges §5).
 *
 * Concepts POO / PHP utilisés :
 * - Classe anonyme étendant Migration : décrit la création (up) et l'annulation (down) du schéma.
 * - Chaînage fluide (fluent interface) : permet de décrire chaque colonne de manière lisible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_report_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Référence vers l'organisation du socle sans clé étrangère inter-modules.
            $table->uuid('organization_id');
            $table->string('code', 60);
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->json('default_filters')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code'], 'reporting_report_defs_org_code_unique');
            $table->index(['organization_id', 'is_active'], 'reporting_report_defs_org_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_report_definitions');
    }
};
