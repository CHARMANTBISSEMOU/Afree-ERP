<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_leave_request_history', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('leave_request_id');
            $t->uuid('employee_id');
            $t->uuid('leave_type_id');
            $t->unsignedSmallInteger('balance_year');
            $t->string('change_type', 30);
            $t->string('previous_status', 12)->nullable();
            $t->string('new_status', 12);
            $t->integer('available_days_after')->nullable();
            $t->integer('pending_days_after')->nullable();
            $t->text('note')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->timestamps();

            $t->index(['organization_id', 'leave_request_id'], 'hr_leave_history_request_index');
            $t->index(['organization_id', 'employee_id'], 'hr_leave_history_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_leave_request_history');
    }
};
