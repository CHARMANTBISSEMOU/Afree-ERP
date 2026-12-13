<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_methods', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('code', 32);
            $t->string('label', 100);
            $t->boolean('active')->default(true);
            $t->boolean('requires_reference')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(10);
            $t->timestamps();

            $t->unique(['organization_id', 'code'], 'billing_payment_methods_org_code_unique');
            $t->index(['organization_id', 'active'], 'billing_payment_methods_org_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payment_methods');
    }
};
