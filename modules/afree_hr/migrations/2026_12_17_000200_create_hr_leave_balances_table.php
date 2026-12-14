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
        Schema::create('hr_leave_balances', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            // Référence logique vers le dossier employé (table hr_employees du bloc dossiers).
            $t->uuid('employee_id');
            $t->uuid('leave_type_id');
            $t->unsignedSmallInteger('year');
            $t->integer('available_days')->default(0);
            $t->integer('pending_days')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->foreign(['organization_id', 'leave_type_id'], 'hr_leave_balances_type_fk')
                ->references(['organization_id', 'id'])->on('hr_leave_types')->restrictOnDelete();
            $t->index(['organization_id', 'leave_type_id'], 'hr_leave_balances_org_type_index');
            $t->unique(['organization_id', 'employee_id', 'leave_type_id', 'year'], 'hr_leave_balances_unique');
            $t->index(['organization_id', 'employee_id'], 'hr_leave_balances_org_employee_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hr_leave_balances ADD CONSTRAINT hr_leave_balances_available_check CHECK (available_days >= 0)');
            DB::statement('ALTER TABLE hr_leave_balances ADD CONSTRAINT hr_leave_balances_pending_check CHECK (pending_days >= 0 AND pending_days <= available_days)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_leave_balances');
    }
};