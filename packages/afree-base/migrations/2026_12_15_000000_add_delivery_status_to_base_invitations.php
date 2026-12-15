<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('base_invitations', function (Blueprint $table): void {
            $table->string('telegram_delivery_status', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('base_invitations', function (Blueprint $table): void {
            $table->dropColumn('telegram_delivery_status');
        });
    }
};
