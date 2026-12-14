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
        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('reference', 32);
            $table->uuid('supplier_id');
            $table->string('supplier_name_snapshot', 200);
            $table->string('status', 32)->default('draft');
            $table->char('currency', 3)->default('XAF');
            $table->decimal('total_excl_tax', 14, 2)->default('0.00');
            $table->decimal('total_tax', 14, 2)->default('0.00');
            $table->decimal('total_incl_tax', 14, 2)->default('0.00');
            $table->decimal('approval_threshold_snapshot', 14, 2)->nullable();
            $table->unsignedSmallInteger('required_approvals')->default(0);
            $table->timestampTz('submitted_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'reference']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'supplier_id']);
            $table->index(['organization_id', 'created_by']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_chk CHECK (status IN ('draft', 'submitted', 'pending_approval', 'open', 'partially_received', 'received', 'cancelled'))"
            );
            DB::statement(
                'ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_totals_chk CHECK (total_excl_tax >= 0 AND total_tax >= 0 AND total_incl_tax >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
