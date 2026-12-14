<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ConversionMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_columns_can_be_rolled_back_and_reapplied(): void
    {
        $migration = require dirname(__DIR__, 2).'/migrations/2026_12_14_000100_add_conversion_to_crm_leads.php';
        $this->assertTrue(Schema::hasColumns('crm_leads', ['converted_partner_id', 'converted_at', 'converted_by']));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('crm_leads', 'converted_at'));
        $this->assertTrue(Schema::hasColumn('crm_leads', 'converted_partner_id'));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('crm_leads', ['converted_at', 'converted_by']));
    }
}
