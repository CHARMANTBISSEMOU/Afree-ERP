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
        Schema::create('hr_leave_requests', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('employee_id');
            $t->uuid('leave_type_id');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedSmallInteger('days');
            $t->string('status', 12)->default('pending');
            $t->text('reason')->nullable();
            $t->unsignedBigInteger('decided_by_user_id')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->foreign(['organization_id', 'leave_type_id'], 'hr_leave_requests_type_fk')
                ->references(['organization_id', 'id'])->on('hr_leave_types')->restrictOnDelete();
            $t->index(['organization_id', 'leave_type_id'], 'hr_leave_requests_org_type_index');
            $t->index(['organization_id', 'status'], 'hr_leave_requests_org_status_index');
            $t->index(['organization_id', 'employee_id', 'starts_on'], 'hr_leave_requests_org_employee_start_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hr_leave_requests ADD CONSTRAINT hr_leave_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");
            DB::statement('ALTER TABLE hr_leave_requests ADD CONSTRAINT hr_leave_requests_period_check CHECK (ends_on >= starts_on)');
            DB::statement('ALTER TABLE hr_leave_requests ADD CONSTRAINT hr_leave_requests_days_check CHECK (days > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_leave_requests');
    }
};