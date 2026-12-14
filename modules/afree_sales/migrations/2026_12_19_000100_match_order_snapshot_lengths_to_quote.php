<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->resize(255, 100, 255, 20, 50);
    }

    public function down(): void
    {
        $this->resize(160, 80, 160, 16, 40);
    }

    private function resize(int $name, int $sku, int $label, int $unit, int $number): void
    {
        // SQLite does not enforce VARCHAR lengths; avoid rebuilding related tables.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }
        Schema::table('sales_orders', function (Blueprint $table) use ($name, $number): void {
            $table->string('customer_name', $name)->change();
            $table->string('number', $number)->change();
        });
        Schema::table('sales_order_lines', function (Blueprint $table) use ($sku, $label, $unit): void {
            $table->string('sku_snapshot', $sku)->change();
            $table->string('label_snapshot', $label)->change();
            $table->string('unit_snapshot', $unit)->change();
        });
    }
};
