<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LeaveMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_leave_tables_exist_with_their_key_columns(): void
    {
        foreach (['hr_leave_types', 'hr_leave_balances', 'hr_leave_requests'] as $table) {
            self::assertTrue(Schema::hasTable($table), "Table manquante : $table");
        }
        self::assertTrue(Schema::hasColumns('hr_leave_types', ['organization_id', 'code', 'name', 'status']));
        self::assertTrue(Schema::hasColumns('hr_leave_balances', ['organization_id', 'employee_id', 'leave_type_id', 'year', 'available_days', 'pending_days']));
        self::assertTrue(Schema::hasColumns('hr_leave_requests', ['organization_id', 'employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'days', 'status']));
    }
}