<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('hr_sensitive_access_logs',function(Blueprint $t): void { $t->bigIncrements('id'); $t->uuid('organization_id')->index(); $t->uuid('employee_id')->index(); $t->uuid('contract_id')->nullable()->index(); $t->unsignedBigInteger('actor_user_id')->index(); $t->string('action',40); $t->string('ip_address',45)->nullable(); $t->string('user_agent',500)->nullable(); $t->timestamp('created_at')->useCurrent(); }); }
 public function down(): void { Schema::dropIfExists('hr_sensitive_access_logs'); }
};
