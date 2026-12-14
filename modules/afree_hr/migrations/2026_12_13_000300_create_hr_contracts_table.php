<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('hr_contracts', function(Blueprint $t): void { $t->uuid('id')->primary(); $t->uuid('organization_id'); $t->uuid('employee_id'); $t->string('contract_number',50); $t->string('contract_type',40); $t->date('start_date'); $t->date('end_date')->nullable(); $t->decimal('salary',14,2)->nullable(); $t->string('currency',3)->default('XAF'); $t->string('status',20)->default('draft'); $t->string('document_path',500)->nullable(); $t->text('notes')->nullable(); $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps(); $t->foreign('employee_id','hr_contract_employee_fk')->references('id')->on('hr_employees')->cascadeOnDelete(); $t->unique(['organization_id','contract_number'],'hr_contracts_org_number_unique'); $t->index('organization_id','hr_contracts_org_index'); $t->index(['organization_id','employee_id'],'hr_contracts_org_employee_index'); $t->index(['organization_id','status'],'hr_contracts_org_status_index'); }); }
 public function down(): void { Schema::dropIfExists('hr_contracts'); }
};
