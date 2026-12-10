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
        Schema::table('base_users', function (Blueprint $t): void {
            $t->string('email')->nullable()->change();
            $t->string('username', 60)->nullable()->unique();
            $t->boolean('local_only')->default(false);
        });
    }
    public function down(): void
    {
        if (DB::table('base_users')->whereNull('email')->exists()) {
            throw new RuntimeException('Assign each username-only account an email before rollback.');
        }
        Schema::table('base_users', function (Blueprint $t): void {
            $t->string('email')->nullable(false)->change();
            $t->dropUnique(['username']);
            $t->dropColumn(['username','local_only']);
        });
    }
};
