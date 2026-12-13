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
        Schema::create('inventory_adjustments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('reference', 32);          // ex. INV-2026-0001
            $table->uuid('warehouse_id');
            $table->string('status', 32)->default('draft');
            $table->string('reason', 255);            // motif général de l'inventaire
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('validated_by')->nullable();
            $table->timestampTz('validated_at')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'warehouse_id']);
            $table->foreign(['organization_id', 'warehouse_id'], 'inventory_adjustments_warehouse_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_warehouses');
        });

        // Contrainte CHECK : PostgreSQL seulement (les tests tournent sur SQLite, qui ne sait pas l'ajouter après coup).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_status_chk CHECK (status IN ('draft','validated','cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustments');
    }
};