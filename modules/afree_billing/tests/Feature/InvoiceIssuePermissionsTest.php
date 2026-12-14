<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvoiceIssuePermissionsTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    private function draft(string $org, string $customerId, int $total = 50000): BillingInvoice
    {
        $invoice = $this->createInvoice($org, $customerId, [
            'number' => null,
            'status' => 'draft',
            'issue_date' => null,
            'due_date' => null,
            'subtotal_amount' => $total,
            'tax_amount' => 0,
            'total_amount' => $total,
        ]);

        DB::table('billing_invoice_lines')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'invoice_id' => $invoice->id,
            'position' => 1,
            'label' => 'Fournitures scolaires',
            'quantity' => 1,
            'unit_price' => $total,
            'tax_amount' => 0,
            'total_amount' => $total,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $invoice;
    }

    private function issueUrl(string $invoiceId): string
    {
        return route('billing.api.invoices.issue', ['invoice' => $invoiceId]);
    }

    public function test_member_with_issue_permission_can_issue_and_replay_returns_200(): void
    {
        Event::fake([InvoiceIssued::class]);
        $org = $this->organization();
        $user = $this->memberWith($org, ['billing.invoice.issue']);
        $invoice = $this->draft($org, $this->createCustomer($org));
        $url = $this->issueUrl($invoice->id);

        $this->actAs($user, $org)->postJson($url)
            ->assertCreated()
            ->assertJsonPath('data.number', 'FAC-'.now()->format('Y').'-0001')
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('replayed', false);

        $this->actAs($user, $org)->postJson($url)
            ->assertOk()
            ->assertJsonPath('replayed', true);

        Event::assertDispatchedTimes(InvoiceIssued::class, 1);
    }

    public function test_member_without_issue_permission_gets_403_and_nothing_changes(): void
    {
        Event::fake([InvoiceIssued::class]);
        $org = $this->organization();
        $this->declarePermission('billing.invoice.issue');
        $user = $this->memberWith($org, []); // accès au module seulement
        $invoice = $this->draft($org, $this->createCustomer($org));

        $this->actAs($user, $org)->postJson($this->issueUrl($invoice->id))
            ->assertForbidden();

        $fresh = $invoice->fresh();
        $this->assertSame('draft', $fresh->status);
        $this->assertNull($fresh->number);
        $this->assertSame(0, DB::table('billing_invoice_sequences')->where('organization_id', $org)->count());
        Event::assertNotDispatched(InvoiceIssued::class);
    }

    public function test_invoice_of_another_organization_is_not_found_and_untouched(): void
    {
        Event::fake([InvoiceIssued::class]);
        $orgA = $this->organization();
        $orgB = $this->organization();
        $userA = $this->memberWith($orgA, ['billing.invoice.issue']);
        $invoiceB = $this->draft($orgB, $this->createCustomer($orgB));

        $this->actAs($userA, $orgA)->postJson($this->issueUrl($invoiceB->id))
            ->assertNotFound();

        $fresh = $invoiceB->fresh();
        $this->assertSame('draft', $fresh->status);
        $this->assertNull($fresh->number);
        $this->assertSame(0, DB::table('billing_invoice_sequences')->where('organization_id', $orgB)->count());
        Event::assertNotDispatched(InvoiceIssued::class);
    }
}
