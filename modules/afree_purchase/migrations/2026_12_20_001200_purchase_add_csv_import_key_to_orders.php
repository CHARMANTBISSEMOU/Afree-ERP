<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->string('csv_import_key', 64)->nullable();
            $table->unique(['organization_id', 'csv_import_key'], 'purchase_orders_org_csv_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropUnique('purchase_orders_org_csv_key_unique');
            $table->dropColumn('csv_import_key');
        });
    }
};
