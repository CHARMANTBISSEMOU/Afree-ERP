<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LeadMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_leads_migration_can_be_rolled_back_and_reapplied(): void
    {
        $migration = require dirname(__DIR__, 2).'/migrations/2026_12_13_000100_create_crm_leads_table.php';

        $migration->down();
        $this->assertFalse(Schema::hasTable('crm_leads'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('crm_leads'));
        $this->assertTrue(Schema::hasColumns('crm_leads', ['organization_id', 'name', 'email', 'phone', 'whatsapp_phone', 'status']));
    }
}
