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
        Schema::create('hr_leave_types', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence vers le socle sans clé étrangère (aucune FK hors du module).
            $t->uuid('organization_id');
            $t->string('code', 30);
            $t->string('name', 120);
            $t->boolean('is_paid')->default(true);
            $t->unsignedSmallInteger('annual_days')->default(0);
            $t->boolean('requires_approval')->default(true);
            $t->string('status', 12)->default('active');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->unique(['organization_id', 'id'], 'hr_leave_types_org_id_unique');
            $t->unique(['organization_id', 'code'], 'hr_leave_types_org_code_unique');
            $t->index(['organization_id', 'status'], 'hr_leave_types_org_status_index');
        });

        // SQLite ne sait pas ajouter une contrainte après coup : les mêmes règles sont
        // vérifiées dans le domaine et testées sur SQLite.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hr_leave_types ADD CONSTRAINT hr_leave_types_status_check CHECK (status IN ('active', 'archived'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_leave_types');
    }
};