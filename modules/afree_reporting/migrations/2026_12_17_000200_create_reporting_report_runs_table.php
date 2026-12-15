<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table de suivi des exécutions et exports de rapports (cahier des charges §5).
 * Stocke uniquement les paramètres techniques (filtres, état, organisation) — jamais d'export public permanent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_report_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('definition_id')->nullable();
            $table->string('report_code', 60);
            $table->unsignedBigInteger('requested_by');
            $table->string('format', 16)->default('screen');
            $table->string('status', 24)->default('completed');
            $table->json('filters');
            $table->string('currency', 12)->default('FCFA');
            $table->string('source_status', 24)->default('active');
            $table->unsignedInteger('row_count')->default(0);
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'report_code', 'created_at'], 'reporting_report_runs_org_code_idx');
            $table->index(['organization_id', 'requested_by'], 'reporting_report_runs_org_user_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reporting_report_runs ADD CONSTRAINT reporting_report_runs_format_check CHECK (format IN ('screen', 'csv', 'pdf'))");
            DB::statement("ALTER TABLE reporting_report_runs ADD CONSTRAINT reporting_report_runs_status_check CHECK (status IN ('pending', 'completed', 'unavailable', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_report_runs');
    }
};
