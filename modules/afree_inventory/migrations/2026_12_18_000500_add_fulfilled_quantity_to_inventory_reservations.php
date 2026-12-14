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
        Schema::table('inventory_reservations', function (Blueprint $table): void {
            $table->decimal('fulfilled_quantity', 15, 3)->default(0);
        });

        DB::table('inventory_reservations')->where('status', 'committed')
            ->update(['fulfilled_quantity' => DB::raw('quantity')]);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_fulfilled_within_quantity CHECK (fulfilled_quantity >= 0 AND fulfilled_quantity <= quantity)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_reservations DROP CONSTRAINT IF EXISTS inventory_reservations_fulfilled_within_quantity');
        }

        Schema::table('inventory_reservations', function (Blueprint $table): void {
            $table->dropColumn('fulfilled_quantity');
        });
    }
};