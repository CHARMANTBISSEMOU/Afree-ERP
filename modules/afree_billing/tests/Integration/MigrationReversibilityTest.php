<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MigrationReversibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_migrations_can_be_rolled_back_and_reapplied(): void
    {
        self::assertTrue(Schema::hasTable('billing_invoices'));
        self::assertTrue(Schema::hasTable('billing_payment_methods'));
        self::assertTrue(Schema::hasTable('billing_payments'));
        self::assertTrue(Schema::hasTable('billing_payment_allocations'));
        self::assertTrue(Schema::hasTable('billing_overdue_notifications'));

        Artisan::call('migrate:rollback', [
            '--path' => 'modules/afree_billing/migrations',
        ]);

        self::assertFalse(Schema::hasTable('billing_overdue_notifications'));
        self::assertFalse(Schema::hasTable('billing_payment_allocations'));
        self::assertFalse(Schema::hasTable('billing_payments'));
        self::assertFalse(Schema::hasTable('billing_payment_methods'));
        self::assertFalse(Schema::hasTable('billing_invoices'));

        Artisan::call('migrate', [
            '--path' => 'modules/afree_billing/migrations',
        ]);

        self::assertTrue(Schema::hasTable('billing_invoices'));
        self::assertTrue(Schema::hasTable('billing_payment_methods'));
        self::assertTrue(Schema::hasTable('billing_payments'));
        self::assertTrue(Schema::hasTable('billing_payment_allocations'));
        self::assertTrue(Schema::hasTable('billing_overdue_notifications'));
    }
}
