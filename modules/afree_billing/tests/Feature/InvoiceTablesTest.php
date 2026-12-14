<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class InvoiceTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_tables_exist(): void
    {
        self::assertTrue(Schema::hasTable('billing_invoices'));
        self::assertTrue(Schema::hasTable('billing_invoice_lines'));
    }
}