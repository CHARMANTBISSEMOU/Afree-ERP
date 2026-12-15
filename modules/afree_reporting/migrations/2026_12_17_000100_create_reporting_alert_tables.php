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
        Schema::create('reporting_alert_rules', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (aucune FK hors du module).
            $t->uuid('organization_id');
            $t->string('code', 40);
            $t->decimal('threshold', 14, 3)->nullable();
            $t->unsignedSmallInteger('grace_days')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();

            $t->unique(['organization_id', 'code'], 'reporting_alert_rules_org_code_unique');
        });

        Schema::create('reporting_alerts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('rule_code', 40);
            $t->string('source_id', 64);
            $t->string('dedup_key', 190);
            $t->string('message', 255);
            $t->string('status', 12)->default('open');
            $t->timestamps();

            $t->unique(['organization_id', 'dedup_key'], 'reporting_alerts_org_dedup_unique');
            $t->index(['organization_id', 'status'], 'reporting_alerts_org_status_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reporting_alerts ADD CONSTRAINT reporting_alerts_status_check CHECK (status IN ('open', 'acknowledged', 'closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_alerts');
        Schema::dropIfExists('reporting_alert_rules');
    }
};
