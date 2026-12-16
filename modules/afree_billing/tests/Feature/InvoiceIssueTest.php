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

    private function organizationWithProfile(): string
    {
        $org = $this->organization();
        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'raison_sociale' => 'Papeterie des Acacias',
            'devise' => 'XAF',
            'cree_le' => now(),
            'modifie_le' => now(),
        ]);

        return $org;
    }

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
        $org = $this->organizationWithProfile();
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
        $org = $this->organizationWithProfile();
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
        $org = $this->organizationWithProfile();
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

    public function test_historical_pdf_does_not_use_a_profile_created_after_issuance(): void
    {
        $org = $this->organization();
        $invoice = $this->createInvoice($org, $this->createCustomer($org), ['number' => 'FAC-ANCIENNE']);
        $user = $this->memberWith($org, ['billing.invoice.read', 'billing.invoice.issue', 'org.profil.modifier']);
        $this->actAs($user, $org)->putJson('/api/v1/org/profile', [
            'raison_sociale' => 'Societe Actuelle',
            'adresse' => '99 rue du Profil Actuel',
            'numero_identification' => 'NIU-ACTUEL',
            'devise' => 'XAF',
        ])->assertOk();

        $this->postJson(route('billing.api.invoices.issue', $invoice->id))->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.number', 'FAC-ANCIENNE');
        $pdf = $this->get(route('billing.api.invoices.pdf', $invoice->id))->assertOk()->getContent();
        $this->assertStringContainsString(iconv('UTF-8', 'Windows-1252', 'Identité de l’émetteur non enregistrée à l’émission.'), $pdf);
        $this->assertStringNotContainsString('Societe Actuelle', $pdf);
        $this->assertStringNotContainsString('NIU-ACTUEL', $pdf);
        $this->assertNull($invoice->fresh()->issuer_snapshot);
    }

    public function test_pdf_keeps_the_official_issuer_identity_after_the_profile_changes(): void
    {
        $org = $this->organization();
        $customer = $this->createCustomer($org);
        $invoice = $this->draft($org, $customer);
        $user = $this->memberWith($org, ['billing.invoice.read', 'billing.invoice.issue', 'org.profil.modifier']);
        $this->actAs($user, $org);
        $this->assertNull($invoice->issuer_snapshot);
        $issue = route('billing.api.invoices.issue', $invoice->id);
        $pdf = route('billing.api.invoices.pdf', $invoice->id);
        $profile = [
            'raison_sociale' => 'Papeterie des Acacias',
            'adresse' => '10 rue des Acacias',
            'numero_identification' => 'NIU-ACACIAS-01',
            'devise' => 'XAF',
        ];
        $this->putJson('/api/v1/org/profile', $profile)->assertOk();
        $issued = $this->postJson($issue)->assertCreated();
        $originalPdf = $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringContainsString('Papeterie des Acacias', $originalPdf);
        $this->assertStringContainsString('10 rue des Acacias', $originalPdf);
        $this->assertStringContainsString('NIU-ACACIAS-01', $originalPdf);

        $this->putJson('/api/v1/org/profile', array_replace($profile, [
            'raison_sociale' => 'Papeterie du Littoral',
            'adresse' => '20 rue du Littoral',
            'numero_identification' => 'NIU-LITTORAL-02',
        ]))->assertOk();
        $this->postJson($issue)->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.number', $issued->json('data.number'));
        $this->assertSame($originalPdf, $this->get($pdf)->assertOk()->getContent());

        $newInvoice = $this->draft($org, $customer);
        $this->postJson(route('billing.api.invoices.issue', $newInvoice->id))->assertCreated();
        $newPdf = $this->get(route('billing.api.invoices.pdf', $newInvoice->id))->assertOk()->getContent();
        $this->assertStringContainsString('Papeterie du Littoral', $newPdf);
        $this->assertStringContainsString('20 rue du Littoral', $newPdf);
        $this->assertStringContainsString('NIU-LITTORAL-02', $newPdf);
    }

    public function test_an_existing_issued_invoice_uses_live_logo_without_changing_the_legal_snapshot(): void
    {
        $org = $this->organizationWithProfile();
        $invoice = $this->draft($org, $this->createCustomer($org));
        $user = $this->memberWith($org, ['billing.invoice.read']);
        app(IssueInvoice::class)->handle($org, $invoice->id);

        $url = route('billing.api.invoices.pdf', $invoice->id);
        $original = $this->actAs($user, $org)->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('/Subtype /Image', $original);

        DB::table('org_profils')->where('organization_id', $org)->update([
            'raison_sociale' => 'Identité nouvelle',
            'fichier_logo_id' => (string) Str::uuid(),
            'logo_mime' => 'image/png',
            'logo_encode' => 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAEUlEQVR4nGP4z8Dwn4HhPwMADvoC/uLqlUwAAAAASUVORK5CYII=',
        ]);
        $branded = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('/Subtype /Image', $branded);
        $this->assertStringContainsString('Papeterie des Acacias', $branded);
        $this->assertStringNotContainsString('Identit', $branded);
    }

    public function test_missing_issuer_profile_preserves_the_draft_and_does_not_consume_a_number(): void
    {
        $org = $this->organization();
        $invoice = $this->draft($org, $this->createCustomer($org));
        $user = $this->memberWith($org, ['billing.invoice.issue']);
        $this->actAs($user, $org)->postJson(route('billing.api.invoices.issue', $invoice->id))
            ->assertUnprocessable();
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->number);
        $this->assertDatabaseCount('billing_invoice_sequences', 0);
    }

    public function test_numbering_is_independent_per_organization_and_isolated(): void
    {
        $orgA = $this->organizationWithProfile();
        $orgB = $this->organizationWithProfile();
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
        $org = $this->organizationWithProfile();
        $invoice = $this->draft($org, $this->createCustomer($org));
        $invoice->forceFill(['status' => 'cancelled'])->save();

        $this->expectException(BillingException::class);
        app(IssueInvoice::class)->handle($org, $invoice->id);
    }
}
