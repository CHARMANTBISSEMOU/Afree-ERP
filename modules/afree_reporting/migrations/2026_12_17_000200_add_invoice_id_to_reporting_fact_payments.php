<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporting_fact_payments', function (Blueprint $t): void {
            // Nullable en base pour les lignes déjà enregistrées ; l'événement l'exige.
            $t->uuid('invoice_id')->nullable();
            $t->index(['organization_id', 'invoice_id'], 'reporting_payments_invoice_index');
            // Un même paiement ne compte qu'une fois, même renvoyé avec un autre event_id.
            $t->unique(['organization_id', 'payment_id'], 'reporting_payments_payment_unique');
        });
    }

    public function down(): void
    {
        Schema::table('reporting_fact_payments', function (Blueprint $t): void {
            $t->dropUnique('reporting_payments_payment_unique');
            $t->dropIndex('reporting_payments_invoice_index');
            $t->dropColumn('invoice_id');
        });
    }
};
