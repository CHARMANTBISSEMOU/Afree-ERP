<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->uuid('delivery_note_id')->nullable();
            $table->unique(['organization_id', 'delivery_note_id']);
            $table->index(['organization_id', 'order_id']);
            $table->dropUnique(['organization_id', 'order_id']);
        });
    }

    public function down(): void
    {
        // Restoring the old uniqueness must fail rather than erase partial invoices.
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->unique(['organization_id', 'order_id']);
        });
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'order_id']);
            $table->dropUnique(['organization_id', 'delivery_note_id']);
            $table->dropColumn('delivery_note_id');
        });
    }
};
