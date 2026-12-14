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

        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['organization_id' => $mine, 'user_id' => $user->id]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'billing_test']);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        $code = ModuleLifecycle::permission('afree_billing');
        DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
        DB::table('base_role_permissions')->insert([
            'role_id' => $role,
            'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
        ]);

        $visible = $this->invoice($mine, 'École Visible');
        $hidden = $this->invoice($other, 'École Cachée');
        $this->actingAs($user)->withSession(['organization_id' => $mine]);

        $this->get('/espace/afree_billing/factures')->assertOk()->assertSee('École Visible')->assertDontSee('École Cachée');
        $this->get('/espace/afree_billing/factures?q=Inconnu')->assertOk()->assertSee('Aucune facture trouvée.');
        $this->get('/espace/afree_billing/factures/'.$visible)->assertOk()->assertSee('École Visible');
        $this->get('/espace/afree_billing/factures/'.$hidden)->assertNotFound();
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