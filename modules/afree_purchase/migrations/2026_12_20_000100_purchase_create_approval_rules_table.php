<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_approval_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name', 120);
            $table->decimal('min_amount', 14, 2)->default('0.00');
            $table->decimal('max_amount', 14, 2)->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->unsignedSmallInteger('required_approvals')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'is_active']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE purchase_approval_rules ADD CONSTRAINT purchase_approval_rules_amounts_chk CHECK (min_amount >= 0 AND (max_amount IS NULL OR max_amount >= min_amount))'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_approval_rules');
    }
};
