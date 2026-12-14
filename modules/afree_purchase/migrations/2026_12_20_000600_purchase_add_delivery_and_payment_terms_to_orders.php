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
            $table->date('expected_delivery_date')->nullable();
            $table->uuid('payment_term_id')->nullable();
            $table->unsignedSmallInteger('payment_term_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropColumn(['expected_delivery_date', 'payment_term_id', 'payment_term_days']);
        });
    }
};
