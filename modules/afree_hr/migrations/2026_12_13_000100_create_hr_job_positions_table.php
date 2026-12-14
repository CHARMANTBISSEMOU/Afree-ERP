<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('hr_job_positions', function(Blueprint $t): void { $t->uuid('id')->primary(); $t->uuid('organization_id')->index('hr_positions_org_index'); $t->string('code',40); $t->string('title',150); $t->text('description')->nullable(); $t->boolean('active')->default(true); $t->timestamps(); $t->unique(['organization_id','code'],'hr_positions_org_code_unique'); $t->index(['organization_id','active'],'hr_positions_org_active_index'); }); }
 public function down(): void { Schema::dropIfExists('hr_job_positions'); }
};
