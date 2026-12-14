<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un compteur par entreprise et par année : FAC-2026-0001, FAC-2026-0002...
        Schema::create('billing_invoice_sequences', function (Blueprint $t): void {
            $t->uuid('organization_id');
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();

            $t->primary(['organization_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoice_sequences');
    }
};
