<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $this->get('/espace/afree_billing/creer-facture')->assertForbidden();
        $this->post('/espace/afree_billing/factures', ['customer_id' => $client, 'lines' => $lines])->assertForbidden();
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    public function test_authorized_creator_creates_a_draft_only_for_an_active_customer_of_the_organization(): void
    {
        $this->withoutVite();
        $mine = $this->organization();
        $other = $this->organization();

        // Le droit billing.invoice.create fonctionne indépendamment du droit billing.invoice.read.
        $creator = $this->memberWith($mine, 'billing_creator', ['billing.invoice.create']);
        $this->actingAs($creator)->withSession(['organization_id' => $mine]);

        $activeClient = $this->customer($mine, 'CLI-1');
        $archivedClient = $this->customer($mine, 'CLI-ARCH', archived: true);
        $stranger = $this->customer($other, 'CLI-2');
        $lines = [['label' => 'Cahier', 'quantity' => '10', 'unit_price' => '500', 'tax_rate' => '19.25']];

        $this->get('/espace/afree_billing/creer-facture')
            ->assertOk()
            ->assertSee('Client CLI-1')
            ->assertDontSee('Client CLI-2')
            ->assertDontSee('Client CLI-ARCH');

        // Refus d'un client d'une autre organisation et d'un client archivé.
        $this->post('/espace/afree_billing/factures', ['customer_id' => $stranger, 'lines' => $lines])
            ->assertSessionHasErrors('customer_id');
        $this->post('/espace/afree_billing/factures', ['customer_id' => $archivedClient, 'lines' => $lines])
            ->assertSessionHasErrors('customer_id');
        $this->assertDatabaseCount('billing_invoices', 0);

        // Création réussie pour le client actif de la bonne organisation.
        $this->post('/espace/afree_billing/factures', ['customer_id' => $activeClient, 'lines' => $lines])
            ->assertRedirect();

        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $mine,
            'customer_id' => $activeClient,
            'source' => 'manual',
            'status' => 'draft',
            'number' => null,
            'subtotal_amount' => 5000,
            'tax_amount' => 963,
            'total_amount' => 5963,
        ]);
        $this->assertDatabaseCount('billing_invoice_lines', 1);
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
