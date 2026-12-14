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
        Schema::create('inventory_reservation_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('reservation_id')->nullable();
            $table->string('operation', 16);
            $table->string('idempotency_key', 120);
            $table->char('request_hash', 64);
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'idempotency_key'], 'inventory_reservation_operations_idempotency_unique');
            $table->index(['organization_id', 'reservation_id']);
            $table->foreign(['organization_id', 'reservation_id'], 'inventory_reservation_operations_reservation_fk')
                ->references(['organization_id', 'id'])
                ->on('inventory_reservations');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inventory_reservation_operations ADD CONSTRAINT inventory_reservation_operations_type_valid CHECK (operation IN ('reserve','release','commit'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservation_operations');
    }
};
