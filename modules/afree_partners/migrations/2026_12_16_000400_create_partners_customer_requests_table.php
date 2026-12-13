<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tâche E3 : mémorise une demande CRM traitée pour qu'un rejeu ne crée pas de doublon.
 *
 * Concepts PHP : migration anonyme Laravel ; `up()` crée la table et `down()` l'enlève pour permettre le rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_customer_requests', function (Blueprint $t): void {
            $t->uuid('organization_id');
            $t->string('request_id', 100);
            // NULL seulement pendant la transaction qui traite la demande.
            $t->uuid('partner_id')->nullable();
            $t->timestamp('created_at')->nullable();

            $t->primary(['organization_id', 'request_id'], 'partners_customer_requests_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners_customer_requests');
    }
};
