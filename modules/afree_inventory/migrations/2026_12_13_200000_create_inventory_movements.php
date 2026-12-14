<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('product_id');
            $t->uuid('warehouse_id');
            $t->string('type', 16);            // receipt, issue, transfer_out, transfer_in
            $t->decimal('quantity', 14, 3);    // toujours > 0
            $t->string('reason', 255);
            $t->string('source_reference', 120)->nullable();
            $t->string('idempotency_key', 120)->nullable();
            $t->string('request_hash', 64)->nullable();
            $t->uuid('transfer_group_id')->nullable();
            $t->string('status', 16)->default('validated');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();

            $t->unique(['organization_id', 'id']);
            $t->unique(['organization_id', 'idempotency_key']);
            $t->index(['organization_id', 'product_id', 'warehouse_id', 'created_at']);
            $t->index(['organization_id', 'transfer_group_id']);
        });

               // SQLite (tests) ne sait pas ajouter une contrainte après coup : on ne les pose que sur PostgreSQL.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_quantity_positive CHECK (quantity > 0)');
            DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_type_valid CHECK (type IN ('receipt','issue','transfer_out','transfer_in','adjustment_in','adjustment_out'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};