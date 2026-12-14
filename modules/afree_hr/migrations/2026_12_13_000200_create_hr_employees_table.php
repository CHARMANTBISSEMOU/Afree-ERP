<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('hr_employees', function(Blueprint $t): void { $t->uuid('id')->primary(); $t->uuid('organization_id'); $t->string('employee_number',40); $t->string('first_name',100); $t->string('last_name',100); $t->string('email',190)->nullable(); $t->string('phone',40)->nullable(); $t->date('birth_date')->nullable(); $t->string('gender',20)->nullable(); $t->string('address',255)->nullable(); $t->date('hire_date'); $t->date('termination_date')->nullable(); $t->string('status',20)->default('active'); $t->uuid('job_position_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->text('notes')->nullable(); $t->unsignedBigInteger('created_by')->nullable(); $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps(); $t->foreign('job_position_id','hr_employee_position_fk')->references('id')->on('hr_job_positions')->nullOnDelete(); $t->unique(['organization_id','employee_number'],'hr_employees_org_number_unique'); $t->unique(['organization_id','email'],'hr_employees_org_email_unique'); $t->unique(['organization_id','user_id'],'hr_employees_org_user_unique'); $t->index('organization_id','hr_employees_org_index'); $t->index(['organization_id','status'],'hr_employees_org_status_index'); $t->index(['organization_id','last_name','first_name'],'hr_employees_org_name_index'); }); }
 public function down(): void { Schema::dropIfExists('hr_employees'); }
};
