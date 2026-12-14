<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('base_users', function (Blueprint $t): void {
            $t->string('contact_phone',16)->nullable();
            $t->boolean('email_notifications')->default(false);
        });
    }
    public function down(): void
    {
        Schema::table('base_users', fn(Blueprint $t) => $t->dropColumn(['contact_phone','email_notifications']));
    }
};
