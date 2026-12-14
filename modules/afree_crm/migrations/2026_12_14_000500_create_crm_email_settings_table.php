<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_email_settings', function (Blueprint $table): void {
            $table->uuid('organization_id')->primary();
            $table->string('profile', 64);
            $table->string('from_email', 254);
            $table->string('reply_to', 254)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_email_settings');
    }
};
