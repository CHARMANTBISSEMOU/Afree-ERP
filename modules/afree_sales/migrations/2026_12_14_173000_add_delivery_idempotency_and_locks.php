<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_delivery_notes', function (Blueprint $table): void {
            $table->string('idempotency_key', 120)->nullable();
            $table->unique(
                ['organization_id', 'idempotency_key'],
                'sales_delivery_notes_org_idempotency_unique'
            );
        });

        Schema::create('sales_delivery_order_locks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('order_id');
            $table->timestamps();

            $table->unique(
                ['organization_id', 'order_id'],
                'sales_delivery_order_locks_org_order_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_delivery_order_locks');

        Schema::table('sales_delivery_notes', function (Blueprint $table): void {
            $table->dropUnique('sales_delivery_notes_org_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
