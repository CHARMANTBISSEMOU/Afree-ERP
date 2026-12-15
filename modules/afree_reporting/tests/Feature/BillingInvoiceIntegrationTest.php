<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Billing\Contracts\Events\InvoiceIssued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BillingInvoiceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_real_invoice_is_counted_once_only_when_modules_are_active(): void
    {
        if (! class_exists(InvoiceIssued::class)) {
            $this->markTestSkipped('Facturation absente.');
        }

        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => $org]);

        event($this->invoice($org));
        $this->assertDatabaseCount('reporting_fact_invoices', 0);

        foreach (['afree_reports', 'afree_billing'] as $module) {
            DB::table('base_module_installations')->insert([
                'organization_id' => $org, 'module_id' => $module, 'state' => 'active', 'manifest' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $event = $this->invoice($org);
        event($event);
        event($event);

        $this->assertDatabaseCount('reporting_fact_invoices', 1);
        $this->assertDatabaseHas('reporting_fact_invoices', ['invoice_id' => $event->invoiceId, 'amount' => 15000]);
    }

    private function invoice(string $org): InvoiceIssued
    {
        return new InvoiceIssued(
            $org, (string) Str::uuid(), (string) Str::uuid(), 'FAC-TEST', (string) Str::uuid(),
            null, 15000, 'XAF', '2026-12-13', '2026-12-31',
        );
    }
}
