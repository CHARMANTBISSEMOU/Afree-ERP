<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('base_organizations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('key')->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('base_memberships', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained('base_users')->cascadeOnDelete();
            $t->foreignUuid('organization_id')->constrained('base_organizations')->cascadeOnDelete();
            $t->boolean('active')->default(true);
            $t->unique(['user_id','organization_id']);
            $t->timestamps();
        });
        Schema::create('base_roles', function (Blueprint $t): void {
            $t->id();
            $t->string('code')->unique();
        });
        Schema::create('base_permissions', function (Blueprint $t): void {
            $t->id();
            $t->string('code')->unique();
        });
        Schema::create('base_role_permissions', function (Blueprint $t): void {
            $t->foreignId('role_id')->constrained('base_roles')->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained('base_permissions')->cascadeOnDelete();
            $t->primary(['role_id','permission_id']);
        });
        Schema::create('base_membership_roles', function (Blueprint $t): void {
            $t->foreignId('membership_id')->constrained('base_memberships')->cascadeOnDelete();
            $t->foreignId('role_id')->constrained('base_roles')->cascadeOnDelete();
            $t->primary(['membership_id','role_id']);
        });
    }
    public function down(): void
    {
        foreach (['base_membership_roles','base_role_permissions','base_permissions','base_roles','base_memberships','base_organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
