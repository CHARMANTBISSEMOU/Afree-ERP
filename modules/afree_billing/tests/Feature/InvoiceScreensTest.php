<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvoiceScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_and_detail_only_show_the_current_organization(): void
    {
        $this->withoutVite();
        $mine = $this->organization();
        $other = $this->organization();

        $user = $this->memberWith($mine, 'billing_reader', ['billing.invoice.read']);

        $visible = $this->invoice($mine, 'École Visible');
        $hidden = $this->invoice($other, 'École Cachée');
        $this->actingAs($user)->withSession(['organization_id' => $mine]);

        $this->get('/espace/afree_billing/factures')->assertOk()->assertSee('École Visible')->assertDontSee('École Cachée');
        $this->get('/espace/afree_billing/factures?q=Inconnu')->assertOk()->assertSee('Aucune facture trouvée.');
        $this->get('/espace/afree_billing/factures/'.$visible)->assertOk()->assertSee('École Visible');
        $this->get('/espace/afree_billing/factures/'.$hidden)->assertNotFound();
    }

    public function test_user_without_read_permission_is_forbidden(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $invoiceId = $this->invoice($org, 'Client Privé');

        // Même avec l'accès module générique, l'absence de billing.invoice.read bloque la lecture.
        $user = $this->memberWith($org, 'billing_no_read', [ModuleLifecycle::permission('afree_billing')]);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->get('/espace/afree_billing/factures')->assertForbidden();
        $this->get('/espace/afree_billing/factures/'.$invoiceId)->assertForbidden();
    }

    public function test_inactive_billing_module_returns_not_found(): void
    {
        $this->withoutVite();
        $org = $this->organization(active: false);
        $user = $this->memberWith($org, 'billing_reader_inactive', ['billing.invoice.read']);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->get('/espace/afree_billing/factures')->assertNotFound();
    }

    public function test_cancelled_invoice_explains_that_no_payment_can_be_recorded(): void
    {
        $org = $this->organization();
        $invoice = $this->invoice($org, 'Client Test');
        $user = $this->memberWith($org, 'billing_cancel_operator', [
            'billing.invoice.read', 'billing.invoice.cancel',
            'afree.modules.afree_billing.read', 'billing.payment.read', 'billing.payment.create',
        ]);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->followingRedirects()->post(route('billing.invoices.cancel', $invoice), ['reason' => 'Doublon'])
            ->assertOk()
            ->assertSeeText('Cette facture est annulée. Aucun paiement ne peut être enregistré.')
            ->assertDontSee(route('billing.payments.create', ['invoice_id' => $invoice]))
            ->assertDontSee(route('billing.invoices.issue', $invoice));
    }

    private function organization(bool $active = true): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $id]);
        if ($active) {
            DB::table('base_module_installations')->insert([
                'organization_id' => $id, 'module_id' => 'afree_billing', 'state' => 'active',
                'manifest' => '{}', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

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

    private function invoice(string $organization, string $customer): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_invoices')->insert([
            'id' => $id, 'organization_id' => $organization, 'customer_id' => (string) Str::uuid(),
            'source' => 'manual', 'customer_name' => $customer, 'currency' => 'XAF', 'created_at' => now(),
        ]);

        return $id;
    }
}
