<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('base_profile_photos', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('base_users')->cascadeOnDelete();
            $table->string('media_type', 20);
            $table->text('encoded_image');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('base_profile_photos');
    }
};