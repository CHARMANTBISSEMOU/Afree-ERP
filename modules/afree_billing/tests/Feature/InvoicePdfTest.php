<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvoicePdfTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    private function invoiceWithLine(string $org, string $customerId, array $overrides = []): BillingInvoice
    {
        $invoice = $this->createInvoice($org, $customerId, array_merge([
            'number' => 'FAC-2026-0001',
            'status' => 'issued',
        ], $overrides));

        DB::table('billing_invoice_lines')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'invoice_id' => $invoice->id,
            'position' => 1,
            'label' => 'Fournitures scolaires',
            'quantity' => 1,
            'unit_price' => (int) $invoice->total_amount,
            'tax_amount' => 0,
            'total_amount' => (int) $invoice->total_amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $invoice;
    }

    private function pdfUrl(string $invoiceId): string
    {
        return route('billing.api.invoices.pdf', ['invoice' => $invoiceId]);
    }

    public function test_member_with_read_permission_downloads_a_real_pdf(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, ['billing.invoice.read']);
        $invoice = $this->invoiceWithLine($org, $this->createCustomer($org));

        $response = $this->actAs($user, $org)->get($this->pdfUrl($invoice->id));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString('FAC-2026-0001.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_member_without_read_permission_gets_403(): void
    {
        $org = $this->organization();
        $this->declarePermission('billing.invoice.read');
        $user = $this->memberWith($org, []);
        $invoice = $this->invoiceWithLine($org, $this->createCustomer($org));

        $this->actAs($user, $org)->get($this->pdfUrl($invoice->id))->assertForbidden();
    }

    public function test_invoice_of_another_organization_is_not_found(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $userA = $this->memberWith($orgA, ['billing.invoice.read']);
        $invoiceB = $this->invoiceWithLine($orgB, $this->createCustomer($orgB));

        $this->actAs($userA, $orgA)->get($this->pdfUrl($invoiceB->id))->assertNotFound();
    }

    public function test_draft_invoice_has_no_pdf(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, ['billing.invoice.read']);
        $draft = $this->invoiceWithLine($org, $this->createCustomer($org), [
            'number' => null,
            'status' => 'draft',
        ]);

        $response = $this->actAs($user, $org)->get($this->pdfUrl($draft->id));

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertNotSame('application/pdf', $response->headers->get('Content-Type'));
    }
}
