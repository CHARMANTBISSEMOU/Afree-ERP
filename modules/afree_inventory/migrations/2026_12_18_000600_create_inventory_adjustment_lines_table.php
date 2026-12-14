<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustment_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('adjustment_id');
            $table->uuid('product_id');                          // référence Catalogue, SANS clé étrangère
            $table->decimal('expected_qty', 14, 3);              // stock physique théorique au moment du comptage
            $table->decimal('counted_qty', 14, 3)->nullable();   // quantité comptée (vide tant que pas compté)
            $table->decimal('difference_qty', 14, 3)->nullable(); // compté - théorique (peut être négatif)
            $table->string('reason', 255)->nullable();           // motif de l'écart (casse, perte, erreur...)
            $table->uuid('movement_id')->nullable();             // mouvement d'ajustement créé à la validation
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'adjustment_id', 'product_id'], 'inventory_adjustment_lines_product_unique');
            $table->index(['organization_id', 'product_id']);
            $table->foreign(['organization_id', 'adjustment_id'], 'inventory_adjustment_lines_adjustment_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_adjustments')
                ->cascadeOnDelete();
        });

        // Contrainte CHECK : PostgreSQL seulement (les tests tournent sur SQLite, qui ne sait pas l'ajouter après coup).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_adjustment_lines ADD CONSTRAINT inventory_adjustment_lines_qty_chk CHECK (expected_qty >= 0 AND (counted_qty IS NULL OR counted_qty >= 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustment_lines');
    }
};