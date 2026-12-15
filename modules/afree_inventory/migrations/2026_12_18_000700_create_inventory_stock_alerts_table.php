<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications « stock sous le seuil » affichées dans l'application.
 * Une alerte est créée quand StockLevelLow est publié, puis marquée « vue » par un utilisateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('product_id');                         // référence Catalogue, sans clé étrangère
            $table->uuid('warehouse_id');
            $table->decimal('available_qty', 15, 3);            // disponible au moment de l'alerte
            $table->decimal('alert_threshold', 15, 3);          // seuil au moment de l'alerte
            $table->string('status', 16)->default('open');      // open = non vue, acknowledged = vue
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'status', 'created_at']);
            $table->index(['organization_id', 'product_id', 'warehouse_id', 'status']);
            $table->foreign(['organization_id', 'warehouse_id'], 'inventory_stock_alerts_warehouse_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_warehouses');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inventory_stock_alerts ADD CONSTRAINT inventory_stock_alerts_status_valid CHECK (status IN ('open','acknowledged'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_alerts');
    }
};
