<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des imports CSV (M2-D, tâche D3) : une ligne par aperçu ou import, sans aucune donnée personnelle des fiches.
 *
 * Concepts POO / PHP utilisés :
 * - Classe anonyme (return new class extends Migration) : la migration est un objet sans nom renvoyé par le fichier.
 * - up() crée et down() annule : une migration doit pouvoir être rejouée dans les deux sens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_imports', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Références vers le socle sans clé étrangère (ADR 0001).
            $t->uuid('organization_id');
            $t->unsignedBigInteger('user_id');
            $t->string('file_name', 190);
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('created_rows')->default(0);
            $t->unsignedInteger('skipped_rows')->default(0);
            $t->unsignedInteger('failed_rows')->default(0);
            // previewed : aperçu (rien enregistré) · completed : import terminé.
            $t->string('status', 12)->default('previewed');
            $t->timestamps();

            $t->index(['organization_id', 'created_at'], 'partners_imports_org_created_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE partners_imports ADD CONSTRAINT partners_imports_status_check CHECK (status IN ('previewed', 'completed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_imports');
    }
};
