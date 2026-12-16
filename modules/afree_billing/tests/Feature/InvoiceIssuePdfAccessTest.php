<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contrôle d'accès de l'émission et du PDF : permissions, isolation entre entreprises, états.
 */
final class InvoiceIssuePdfAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILE_CONTRACT = 'Afree\\Organisation\\Contracts\\Services\\OrganizationProfileQuery';

    public function test_issue_is_forbidden_without_the_issue_permission(): void
    {
        $org = $this->organization();
        $invoice = $this->invoice($org, 'draft');
        $reader = $this->memberWith($org, 'billing_reader_only', ['billing.invoice.read']);
        $this->actingAs($reader)->withSession(['organization_id' => $org]);

        $this->post('/espace/afree_billing/factures/'.$invoice.'/emettre')->assertForbidden();

        $row = DB::table('billing_invoices')->where('id', $invoice)->first();
        $this->assertSame('draft', $row->status);
        $this->assertNull($row->number);
    }

    public function test_issue_of_another_organization_invoice_is_refused_and_nothing_changes(): void
    {
        $mine = $this->organization();
        $other = $this->organization();
        $foreign = $this->invoice($other, 'draft');
        $user = $this->memberWith($mine, 'billing_issuer', ['billing.invoice.read', 'billing.invoice.issue']);
        $this->actingAs($user)->withSession(['organization_id' => $mine]);

        $this->post('/espace/afree_billing/factures/'.$foreign.'/emettre')->assertNotFound();
        $row = DB::table('billing_invoices')->where('id', $foreign)->first();
        $this->assertSame('draft', $row->status);
        $this->assertNull($row->number);
    }

    public function test_issue_of_an_empty_draft_shows_the_error_without_numbering_the_invoice(): void
    {
        $org = $this->organization();
        $invoice = $this->invoice($org, 'draft');
        DB::table('billing_invoice_lines')->where('invoice_id', $invoice)->delete();
        $user = $this->memberWith($org, 'billing_issuer_empty_draft', ['billing.invoice.read', 'billing.invoice.issue']);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $detail = '/espace/afree_billing/factures/'.$invoice;
        $this->followingRedirects()->post($detail.'/emettre')
            ->assertOk()
            ->assertSeeText('Impossible d’émettre une facture sans ligne.');

        $this->assertDatabaseHas('billing_invoices', [
            'id' => $invoice,
            'status' => 'draft',
            'number' => null,
            'issue_date' => null,
        ]);
        $this->assertDatabaseCount('billing_invoice_sequences', 0);
    }

    public function test_pdf_requires_the_read_permission(): void
    {
        $org = $this->organization();
        $invoice = $this->invoice($org, 'issued', 'FAC-2026-0001');
        $user = $this->memberWith($org, 'billing_no_read_pdf', []);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->get('/espace/afree_billing/factures/'.$invoice.'/pdf')->assertForbidden();
    }

    public function test_pdf_of_another_organization_is_not_found(): void
    {
        $mine = $this->organization();
        $other = $this->organization();
        $foreign = $this->invoice($other, 'issued', 'FAC-2026-0001');
        $user = $this->memberWith($mine, 'billing_reader_pdf', ['billing.invoice.read']);
        $this->bindIssuerProfile();
        $this->actingAs($user)->withSession(['organization_id' => $mine]);

        $this->get('/espace/afree_billing/factures/'.$foreign.'/pdf')->assertNotFound();
    }

    public function test_pdf_is_not_available_for_a_draft_or_a_cancelled_invoice(): void
    {
        $org = $this->organization();
        $draft = $this->invoice($org, 'draft');
        $cancelled = $this->invoice($org, 'cancelled');
        $user = $this->memberWith($org, 'billing_reader_pdf2', ['billing.invoice.read']);
        $this->bindIssuerProfile();
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->get('/espace/afree_billing/factures/'.$draft.'/pdf')->assertNotFound();
        $this->get('/espace/afree_billing/factures/'.$cancelled.'/pdf')->assertNotFound();
    }

    public function test_issued_invoice_pdf_is_downloaded_with_its_number(): void
    {
        $org = $this->organization();
        $invoice = $this->invoice($org, 'issued', 'FAC-2026-0007');
        $user = $this->memberWith($org, 'billing_reader_pdf3', ['billing.invoice.read']);
        $this->bindIssuerProfile();
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $response = $this->get('/espace/afree_billing/factures/'.$invoice.'/pdf');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('FAC-2026-0007.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    private function bindIssuerProfile(): void
    {
        $this->app->bind(self::PROFILE_CONTRACT, static fn (): object => new class
        {
            public function findByOrganization(string $organizationId): object
            {
                return (object) [
                    'legalName' => 'Entreprise Test SARL',
                    'address' => 'BP 100, Douala',
                    'city' => 'Douala',
                    'country' => 'CM',
                    'taxId' => 'M123456789',
                    'email' => 'contact@test.cm',
                    'phone' => '+237600000000',
                ];
            }
        });
    }

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $id]);
        DB::table('base_module_installations')->insert([
            'organization_id' => $id, 'module_id' => 'afree_billing', 'state' => 'active',
            'manifest' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param list<string> $permissions */
    private function memberWith(string $organization, string $roleCode, array $permissions): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['organization_id' => $organization, 'user_id' => $user->id]);
        DB::table('base_roles')->insertOrIgnore(['code' => $roleCode]);
        $role = (int) DB::table('base_roles')->where('code', $roleCode)->value('id');
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);

        foreach ($permissions as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $role,
                'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }

        return $user;
    }

    private function invoice(string $organization, string $status, ?string $number = null): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_invoices')->insert([
            'id' => $id, 'organization_id' => $organization, 'customer_id' => (string) Str::uuid(),
            'source' => 'manual', 'number' => $number, 'status' => $status, 'customer_name' => 'École Test',
            'currency' => 'XAF', 'issue_date' => $number ? '2026-12-15' : null, 'due_date' => $number ? '2026-12-30' : null,
            'subtotal_amount' => 50000, 'tax_amount' => 0, 'total_amount' => 50000, 'created_at' => now(),
        ]);
        DB::table('billing_invoice_lines')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization, 'invoice_id' => $id, 'position' => 1,
            'label' => 'Fournitures', 'quantity' => 1, 'unit_price' => 50000, 'tax_rate' => 0,
            'tax_amount' => 0, 'total_amount' => 50000, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
