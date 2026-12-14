<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute les deux courriels utilisés selon le rôle du partenaire : facturation client et commandes fournisseur.
 *
 * Concepts PHP : Laravel exécute cette classe anonyme via `up()` à l'installation et `down()` au retour arrière.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners_partners', function (Blueprint $table): void {
            $table->string('customer_billing_email', 190)->nullable();
            $table->string('supplier_order_email', 190)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partners_partners', function (Blueprint $table): void {
            $table->dropColumn(['customer_billing_email', 'supplier_order_email']);
        });
    }
};
