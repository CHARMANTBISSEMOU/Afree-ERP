<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->uuid('purchase_order_id');
            $table->unsignedBigInteger('approver_id');
            $table->string('reason', 255)->nullable();
            $table->timestampTz('approved_at');
            $table->timestampsTz();

            $table->foreign('purchase_order_id')
                ->references('id')
                ->on('purchase_orders')
                ->onDelete('cascade');

            $table->unique(['organization_id', 'purchase_order_id', 'approver_id'], 'purchase_order_approvals_unique');
            $table->index(['organization_id', 'purchase_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_approvals');
    }
};
