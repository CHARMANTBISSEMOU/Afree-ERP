<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Toutes les migrations du CRM s'annulent puis se rejouent, sans toucher aux tables des autres modules. */
final class AllMigrationsReversibleTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['crm_leads', 'crm_opportunities', 'crm_activities'];

    public function test_crm_migrations_roll_back_in_reverse_order_and_reapply(): void
    {
        $files = glob(dirname(__DIR__, 2).'/migrations/*.php') ?: [];
        sort($files);
        $this->assertNotEmpty($files);
        $migrations = array_map(static fn (string $file) => require $file, $files);
        $foreign = array_values(array_filter(
            Schema::getTableListing(),
            static fn (string $table): bool => ! str_contains($table, 'crm_'),
        ));

        foreach (array_reverse($migrations) as $migration) {
            $migration->down();
        }
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table.' doit disparaître au retour arrière');
        }
        $this->assertSame($foreign, array_values(array_filter(
            Schema::getTableListing(),
            static fn (string $table): bool => ! str_contains($table, 'crm_'),
        )), 'Le retour arrière ne doit toucher aucune table hors crm_');

        foreach ($migrations as $migration) {
            $migration->up();
        }
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table.' doit être recréée');
        }
        $this->assertTrue(Schema::hasColumns('crm_leads', ['converted_partner_id', 'converted_at', 'converted_by']));
    }
}
