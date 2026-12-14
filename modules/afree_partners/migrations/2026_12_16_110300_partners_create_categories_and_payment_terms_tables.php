<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crée les tables partners_categories et partners_payment_terms et ajoute
 * les clés étrangères internes depuis partners_partners (tâche B4, issue #90).
 *
 * Concepts POO / PHP utilisés :
 * - Migration réversible (up / down) : supprime d'abord les clés étrangères avant de supprimer les tables.
 * - Index uniques partiels WHERE deleted_at IS NULL : autorisent la recréation après suppression logique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners_categories', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 120);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->index(['organization_id', 'is_active'], 'partners_categories_org_active_index');
        });

        DB::statement('CREATE UNIQUE INDEX partners_categories_org_name_unique ON partners_categories (organization_id, name) WHERE deleted_at IS NULL');

        Schema::create('partners_payment_terms', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('code', 32);
            $t->string('label', 120);
            $t->integer('days')->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->index(['organization_id', 'is_active'], 'partners_payment_terms_org_active_index');
        });

        DB::statement('CREATE UNIQUE INDEX partners_payment_terms_org_code_unique ON partners_payment_terms (organization_id, code) WHERE deleted_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE partners_payment_terms ADD CONSTRAINT partners_payment_terms_days_check CHECK (days >= 0)');
        }

        Schema::table('partners_partners', function (Blueprint $t): void {
            $t->index(['organization_id', 'category_id'], 'partners_partners_org_category_index');
            $t->index(['organization_id', 'payment_term_id'], 'partners_partners_org_payment_term_index');

            if (DB::getDriverName() !== 'sqlite') {
                $t->foreign('category_id', 'partners_partners_category_fk')
                    ->references('id')
                    ->on('partners_categories')
                    ->onDelete('set null');

                $t->foreign('payment_term_id', 'partners_partners_payment_term_fk')
                    ->references('id')
                    ->on('partners_payment_terms')
                    ->onDelete('set null');
            }
        });
    }

    public function down(): void
    {
        Schema::table('partners_partners', function (Blueprint $t): void {
            if (DB::getDriverName() !== 'sqlite') {
                $t->dropForeign('partners_partners_category_fk');
                $t->dropForeign('partners_partners_payment_term_fk');
            }
            $t->dropIndex('partners_partners_org_category_index');
            $t->dropIndex('partners_partners_org_payment_term_index');
        });

        Schema::dropIfExists('partners_payment_terms');
        Schema::dropIfExists('partners_categories');
    }
};
