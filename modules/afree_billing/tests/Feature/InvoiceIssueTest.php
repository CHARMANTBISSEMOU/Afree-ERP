<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Application\Invoice\IssueInvoice;
use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvoiceIssueTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    private function draft(string $org, string $customerId, bool $withLine = true, int $total = 50000): BillingInvoice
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

        if ($withLine) {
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
        }

        return $invoice;
    }

    public function test_issue_gives_sequential_numbers_and_freezes_the_invoice(): void
    {
        Event::fake([InvoiceIssued::class]);
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'École Les Flamboyants');
        $issue = app(IssueInvoice::class);
        $year = now()->format('Y');

        $a = $issue->handle($org, $this->draft($org, $customerId)->id);
        $b = $issue->handle($org, $this->draft($org, $customerId)->id);

        $this->assertSame("FAC-{$year}-0001", $a['invoice']->number);
        $this->assertSame("FAC-{$year}-0002", $b['invoice']->number);
        $this->assertSame('issued', $a['invoice']->status);
        $this->assertSame('École Les Flamboyants', $a['invoice']->fresh()->customer_name);
        $this->assertNotNull($a['invoice']->fresh()->due_date);
        Event::assertDispatchedTimes(InvoiceIssued::class, 2);
    }

    public function test_replaying_the_issue_keeps_the_same_number_and_publishes_once(): void
    {
        Event::fake([InvoiceIssued::class]);
        $org = $this->organization();
        $invoice = $this->draft($org, $this->createCustomer($org));
        $issue = app(IssueInvoice::class);

        $first = $issue->handle($org, $invoice->id);
        $second = $issue->handle($org, $invoice->id);

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['invoice']->number, $second['invoice']->number);
        $this->assertSame(1, (int) DB::table('billing_invoice_sequences')->where('organization_id', $org)->value('last_number'));
        Event::assertDispatchedTimes(InvoiceIssued::class, 1);
    }

    public function test_failed_issue_consumes_no_number(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org);
        $issue = app(IssueInvoice::class);

        try {
            $issue->handle($org, $this->draft($org, $customerId, withLine: false)->id);
            $this->fail('Une facture sans ligne ne doit pas être émise.');
        } catch (BillingException $e) {
            $this->assertSame(BillingException::CODE_INVALID, $e->errorCode());
        }

        $ok = $issue->handle($org, $this->draft($org, $customerId)->id);
        $this->assertSame('FAC-'.now()->format('Y').'-0001', $ok['invoice']->number);
    }

    public function test_numbering_is_independent_per_organization_and_isolated(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $invoiceA = $this->draft($orgA, $this->createCustomer($orgA));
        $invoiceB = $this->draft($orgB, $this->createCustomer($orgB));
        $issue = app(IssueInvoice::class);

        $this->assertSame($issue->handle($orgA, $invoiceA->id)['invoice']->number, $issue->handle($orgB, $invoiceB->id)['invoice']->number);

        $this->expectException(BillingException::class);
        $this->expectExceptionMessage('Facture introuvable.');
        $issue->handle($orgB, $invoiceA->id); // la facture de A est introuvable pour B
    }

    public function test_cancelled_invoice_cannot_be_issued(): void
    {
        $org = $this->organization();
        $invoice = $this->draft($org, $this->createCustomer($org));
        $invoice->forceFill(['status' => 'cancelled'])->save();

        $this->expectException(BillingException::class);
        app(IssueInvoice::class)->handle($org, $invoice->id);
    }
}
