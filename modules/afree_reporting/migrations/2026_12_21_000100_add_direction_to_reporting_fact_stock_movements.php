<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporting_fact_stock_movements', function (Blueprint $t): void {
            // La quantité de Stocks est toujours positive : le type donne le sens.
            $t->string('movement_type', 16)->nullable();
            $t->uuid('warehouse_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reporting_fact_stock_movements', function (Blueprint $t): void {
            $t->dropColumn(['movement_type', 'warehouse_id']);
        });
    }
};
