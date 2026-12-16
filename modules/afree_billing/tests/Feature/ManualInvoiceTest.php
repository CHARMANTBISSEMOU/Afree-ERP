<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Events\InvoiceGenerated;
use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Events\InvoicePaid;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ManualInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reader_profile_is_forbidden_from_creating_an_invoice(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $reader = $this->memberWith($org, 'billing_reader_only', [
            ModuleLifecycle::permission('afree_billing'),
            'billing.invoice.read',
        ]);
        $client = $this->customer($org, 'CLI-READ');
        $lines = [['label' => 'Cahier', 'quantity' => '2', 'unit_price' => '500', 'tax_rate' => '0']];

        $this->actingAs($reader)->withSession(['organization_id' => $org]);

        $this->get('/espace/afree_billing/factures')->assertOk()->assertDontSee('Nouvelle facture');
        $this->get('/espace/afree_billing/creer-facture')->assertForbidden();
        $this->post('/espace/afree_billing/factures', ['customer_id' => $client, 'lines' => $lines])->assertForbidden();
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    public function test_authorized_creator_creates_a_draft_only_for_an_active_customer_of_the_organization(): void
    {
        $this->withoutVite();
        $mine = $this->organization();
        $other = $this->organization();

        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $mine,
            'raison_sociale' => 'Papeterie de test', 'devise' => 'EUR',
            'cree_le' => now(), 'modifie_le' => now(),
        ]);

        // La caisse exige de lire le Catalogue, pas de lire les factures.
        $legacyCreator = $this->memberWith($mine, 'billing_legacy_creator', ['billing.invoice.create']);
        $this->actingAs($legacyCreator)->withSession(['organization_id' => $mine])
            ->get(route('billing.invoices.create'))->assertOk()->assertSee('Catalogue indisponible')
            ->assertDontSee('Enregistrer le brouillon');
        $product = $this->counterProduct($mine, 'EUR', '500', '19.250');
        $creator = $this->memberWith($mine, 'billing_creator', [
            'billing.invoice.create', ModuleLifecycle::permission('afree_catalog'), 'catalog.product.read',
        ]);
        $this->actingAs($creator)->withSession(['organization_id' => $mine]);

        $activeClient = $this->customer($mine, 'CLI-1');
        $archivedClient = $this->customer($mine, 'CLI-ARCH', archived: true);
        $stranger = $this->customer($other, 'CLI-2');
        $lines = [['catalog_id' => $product, 'quantity' => '10']];

        $this->get('/espace/afree_billing/creer-facture')
            ->assertOk()
            ->assertSee('Client CLI-1')
            ->assertViewHas('currency', 'EUR')
            ->assertSee('name="counter" value="1"', false)
            ->assertDontSee('Toutes les factures')
            ->assertDontSee('Client CLI-2')
            ->assertDontSee('Client CLI-ARCH');

        // Refus d'un client d'une autre organisation et d'un client archivé.
        $this->post('/espace/afree_billing/factures', ['counter' => '1', 'customer_id' => $stranger, 'lines' => $lines])
            ->assertSessionHasErrors('customer_id');
        $this->post('/espace/afree_billing/factures', ['counter' => '1', 'customer_id' => $archivedClient, 'lines' => $lines])
            ->assertSessionHasErrors('customer_id');
        $this->assertDatabaseCount('billing_invoices', 0);

        // Création réussie pour le client actif de la bonne organisation.
        $this->followingRedirects()
            ->post('/espace/afree_billing/factures', ['counter' => '1', 'customer_id' => $activeClient, 'lines' => $lines])
            ->assertOk()
            ->assertSee('Le brouillon a été enregistré.')
            ->assertDontSee('Toutes les factures');

        $invoice = DB::table('billing_invoices')->where('customer_id', $activeClient)->value('id');
        $this->get(route('billing.invoices.show', $invoice))->assertForbidden();

        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $mine,
            'customer_id' => $activeClient,
            'source' => 'manual',
            'status' => 'draft',
            'number' => null,
            'currency' => 'EUR',
            'subtotal_amount' => 500000,
            'tax_amount' => 96250,
            'total_amount' => 596250,
        ]);
        $this->assertDatabaseCount('billing_invoice_lines', 1);
    }

    public function test_creator_with_read_access_sees_the_saved_draft(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $creator = $this->memberWith($org, 'billing_creator_and_reader', [
            'billing.invoice.create',
            'billing.invoice.read',
        ]);
        $client = $this->customer($org, 'CLI-FULL');

        $this->actingAs($creator)->withSession(['organization_id' => $org]);
        $this->get('/espace/afree_billing/factures')->assertOk()->assertSee('Nouvelle facture');
        $this->followingRedirects()->post('/espace/afree_billing/factures', [
            'customer_id' => $client,
            'lines' => [['label' => 'Cahier', 'quantity' => 2, 'unit_price' => 500]],
        ])->assertOk()
            ->assertSee('Le brouillon a été enregistré.')
            ->assertSee('Facture sans numéro')
            ->assertSee('Retour aux factures');

        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org, 'customer_id' => $client,
            'currency' => 'XAF', 'status' => 'draft',
        ]);
    }

    public function test_walk_in_without_partner_can_be_issued_printed_and_fully_or_partly_settled(): void
    {
        $this->withoutVite();
        Event::fake([InvoiceGenerated::class, InvoiceIssued::class, InvoicePaid::class]);
        $org = $this->organization();
        $product = $this->counterProduct($org, 'XAF', '500');
        $rights = [
            ModuleLifecycle::permission('afree_catalog'), 'catalog.product.read',
            ModuleLifecycle::permission('afree_billing'), 'billing.invoice.create', 'billing.invoice.read',
            'billing.invoice.issue', 'billing.payment.read', 'billing.payment.create', 'billing.creditnote.create',
        ];
        $this->actingAs($this->memberWith($org, 'billing_walk_in', $rights))->withSession(['organization_id' => $org]);
        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org,
            'raison_sociale' => 'Dorf Super', 'devise' => 'XAF',
            'cree_le' => now(), 'modifie_le' => now(),
        ]);

        $this->get(route('billing.invoices.create'))->assertOk()->assertSee('Client de passage')
            ->assertSee('Enregistrer le brouillon');
        $lines = [['catalog_id' => $product, 'quantity' => '2']];
        $this->post(route('billing.invoices.store'), ['counter' => '1', 'customer_id' => 'passage', 'lines' => $lines])
            ->assertRedirect()->assertSessionHasNoErrors();
        $id = (string) DB::table('billing_invoices')->where('organization_id', $org)->value('id');
        $this->assertDatabaseHas('billing_invoices', [
            'id' => $id, 'organization_id' => $org, 'customer_id' => $id, 'customer_name' => 'Client de passage',
            'customer_tax_id' => null, 'customer_address' => null, 'source' => 'manual', 'status' => 'draft',
        ]);
        $this->assertDatabaseCount('partners_partners', 0);
        Event::assertDispatched(InvoiceGenerated::class, fn ($event) => $event->invoiceId === $id && $event->customerId === $id);
        $this->post(route('billing.invoices.store'), ['counter' => '1', 'customer_id' => $id, 'lines' => $lines])->assertSessionHasErrors('customer_id');

        $this->post(route('billing.invoices.issue', $id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_invoices', [
            'id' => $id, 'customer_name' => 'Client de passage', 'status' => 'issued',
            'due_date' => now()->toDateString(),
        ]);
        Event::assertDispatched(InvoiceIssued::class, fn ($event) => $event->invoiceId === $id && $event->customerId === $id);
        $this->get(route('billing.invoices.pdf', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('Client : Client de passage');
        $this->get(route('billing.payments.create', ['invoice_id' => $id]))->assertOk()
            ->assertViewHas('selectedCustomerId', $id)->assertSee('Client de passage');

        $this->post(route('billing.invoices.store'), ['counter' => '1', 'customer_id' => 'passage', 'lines' => $lines])->assertRedirect()->assertSessionHasNoErrors();
        $otherId = (string) DB::table('billing_invoices')->where('organization_id', $org)->where('id', '!=', $id)->value('id');
        $this->post(route('billing.invoices.issue', $otherId))->assertRedirect()->assertSessionHasNoErrors();

        $payment = [
            'customer_id' => $id, 'payment_date' => now()->toDateString(), 'method_code' => 'cash',
            'currency' => 'XAF', 'amount' => '400', 'idempotency_key' => 'walk-in-partial',
        ];
        $this->post(route('billing.payments.store'), $payment)->assertSessionHasErrors('payment');
        $this->post(route('billing.payments.store'), $payment + [
            'allocations' => [['invoice_id' => $otherId, 'amount' => '400']],
        ])->assertSessionHasErrors('payment');
        $this->post(route('billing.payments.store'), $payment + [
            'allocations' => [['invoice_id' => $id, 'amount' => '300']],
        ])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('billing_payments', 0);

        $partial = $payment + ['allocations' => [['invoice_id' => $id, 'amount' => '400']]];
        $this->post(route('billing.payments.store'), $partial)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('billing.payments.store'), $partial)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('billing_payments', 1);
        $this->assertDatabaseHas('billing_invoices', ['id' => $id, 'status' => 'partially_paid']);
        $this->assertDatabaseHas('billing_payments', ['customer_id' => $id, 'customer_name' => 'Client de passage', 'unallocated_amount' => 0]);

        $this->post(route('billing.invoices.credit-notes.store', $id), [
            'amount' => '100', 'reason' => 'Retour article', 'idempotency_key' => 'walk-in-credit',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_credit_notes', ['invoice_id' => $id, 'amount' => 100]);
        $this->post(route('billing.payments.store'), array_replace($payment, [
            'amount' => '500', 'idempotency_key' => 'walk-in-rest',
            'allocations' => [['invoice_id' => $id, 'amount' => '500']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_invoices', ['id' => $id, 'status' => 'settled']);
        $this->assertDatabaseHas('billing_invoices', ['id' => $otherId, 'status' => 'issued']);

        $this->post(route('billing.payments.store'), array_replace($payment, [
            'customer_id' => $otherId, 'amount' => '1000', 'idempotency_key' => 'walk-in-full',
            'allocations' => [['invoice_id' => $otherId, 'amount' => '1000']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_invoices', ['id' => $otherId, 'status' => 'paid']);
        Event::assertDispatched(InvoicePaid::class, fn ($event) => $event->invoiceId === $otherId);
        $this->assertDatabaseCount('partners_partners', 0);

        $otherOrg = $this->organization();
        $this->actingAs($this->memberWith($otherOrg, 'billing_walk_in_other_org', $rights))->withSession(['organization_id' => $otherOrg]);
        $this->get(route('billing.invoices.pdf', $id))->assertNotFound();
        $this->post(route('billing.payments.store'), array_replace($partial, [
            'idempotency_key' => 'walk-in-foreign',
        ]))->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('billing_payments', 3);
    }

    private function counterProduct(string $organization, string $currency, string $unitPrice, ?string $taxRate = null): string
    {
        DB::table('base_module_installations')->insert([
            'organization_id' => $organization, 'module_id' => 'afree_catalog', 'state' => 'active',
            'manifest' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $unit = (string) Str::uuid();
        DB::table('catalog_units')->insert(['id' => $unit, 'organization_id' => $organization, 'code' => 'PC', 'name' => 'Pièce']);
        $tax = $taxRate === null ? null : (string) Str::uuid();
        if ($tax !== null) {
            DB::table('catalog_tax_rates')->insert(['id' => $tax, 'organization_id' => $organization, 'name' => 'TVA test', 'rate' => $taxRate]);
        }
        $product = (string) Str::uuid();
        DB::table('catalog_products')->insert([
            'id' => $product, 'organization_id' => $organization, 'sku' => 'CAHIER', 'name' => 'Cahier',
            'type' => 'stockable', 'unit_id' => $unit, 'tax_rate_id' => $tax, 'standard_price' => $unitPrice,
            'currency' => $currency,
        ]);

        return $product;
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

    private function customer(string $organization, string $reference, bool $archived = false): string
    {
        $id = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $id,
            'organization_id' => $organization,
            'reference' => $reference,
            'name' => 'Client '.$reference,
            'is_customer' => true,
            'status' => $archived ? 'archived' : 'active',
            'archived_at' => $archived ? now() : null,
        ]);

        return $id;
    }
}
