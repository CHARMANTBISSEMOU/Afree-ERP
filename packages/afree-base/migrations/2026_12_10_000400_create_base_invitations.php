<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('base_invitations', function (Blueprint $t): void {
            $t->id();
            $t->foreignUuid('organization_id')->constrained('base_organizations')->cascadeOnDelete();
            $t->foreignId('inviter_id')->constrained('base_users')->cascadeOnDelete();
            $t->string('channel', 8);
            $t->string('recipient');
            $t->char('token_hash', 64)->unique();
            $t->string('code_hash');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamp('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('base_invitations'); }
};