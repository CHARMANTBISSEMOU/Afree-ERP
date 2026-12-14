<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature\Leave;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LeaveMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_leave_types_cannot_be_referenced_from_another_organization(): void
    {
        $organization = (string) Str::uuid();
        $other = (string) Str::uuid();
        $type = (string) Str::uuid();
        DB::table('hr_leave_types')->insert([
            'id' => $type, 'organization_id' => $organization, 'code' => 'ANNUAL', 'name' => 'Annuel',
        ]);

        $fields = [
            'hr_leave_balances' => ['year' => 2026],
            'hr_leave_requests' => ['starts_on' => '2026-12-21', 'ends_on' => '2026-12-21', 'days' => 1],
        ];
        foreach ($fields as $table => $extra) {
            $row = ['id' => (string) Str::uuid(), 'organization_id' => $organization,
                'employee_id' => (string) Str::uuid(), 'leave_type_id' => $type] + $extra;
            DB::table($table)->insert($row);
            $row['id'] = (string) Str::uuid();
            $row['organization_id'] = $other;
            try {
                DB::transaction(fn () => DB::table($table)->insert($row));
                self::fail("$table a accepté un type de congé externe.");
            } catch (QueryException $exception) {
                self::assertContains($exception->errorInfo[0], ['23000', '23503']);
            }
            $this->assertDatabaseCount($table, 1);
        }
    }

    public function test_leave_migrations_can_be_reversed_and_reapplied(): void
    {
        $paths = glob(dirname(__DIR__, 3).'/migrations/*_create_hr_leave_*_table.php');
        self::assertCount(4, $paths);
        $migrations = array_map(static fn (string $path) => require $path, $paths);
        foreach (array_reverse($migrations) as $migration) {
            $migration->down();
        }
        foreach (['hr_leave_request_history', 'hr_leave_requests', 'hr_leave_balances', 'hr_leave_types'] as $table) {
            self::assertFalse(Schema::hasTable($table));
        }
        foreach ($migrations as $migration) {
            $migration->up();
        }
        $this->test_leave_tables_exist_with_their_key_columns();
    }

    public function test_leave_tables_exist_with_their_key_columns(): void
    {
        foreach (['hr_leave_types', 'hr_leave_balances', 'hr_leave_requests'] as $table) {
            self::assertTrue(Schema::hasTable($table), "Table manquante : $table");
        }
        self::assertTrue(Schema::hasColumns('hr_leave_types', ['organization_id', 'code', 'name', 'status']));
        self::assertTrue(Schema::hasColumns('hr_leave_balances', ['organization_id', 'employee_id', 'leave_type_id', 'year', 'available_days', 'pending_days']));
        self::assertTrue(Schema::hasColumns('hr_leave_requests', ['organization_id', 'employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'days', 'status']));
        self::assertTrue(Schema::hasColumns('hr_leave_request_history', ['organization_id', 'leave_request_id', 'balance_year', 'change_type', 'previous_status', 'new_status', 'actor_user_id']));
    }
}