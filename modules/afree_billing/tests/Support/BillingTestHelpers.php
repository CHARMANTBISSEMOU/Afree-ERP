<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait BillingTestHelpers
{
    protected function organization(bool $billingActive = true, bool $partnersActive = true): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert([
            'id' => $id,
            'key' => (string) Str::uuid(),
        ]);

        if ($partnersActive) {
            $this->setModuleState($id, 'afree_partners', 'active');
        }
        if ($billingActive) {
            $this->setModuleState($id, 'afree_billing', 'active');
        }

        return $id;
    }

    protected function setModuleState(string $organizationId, string $moduleId, string $state): void
    {
        DB::table('base_module_installations')->upsert(
            [[
                'organization_id' => $organizationId,
                'module_id' => $moduleId,
                'state' => $state,
                'manifest' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at'],
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function memberWith(
        string $organizationId,
        array $permissions,
        bool $moduleAccess = true,
        ?string $roleCode = null,
    ): User {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $organizationId,
        ]);

        $code = $roleCode ?? 'role_'.Str::lower(Str::random(10));
        $roleId = DB::table('base_roles')->where('code', $code)->value('id')
            ?? DB::table('base_roles')->insertGetId(['code' => $code]);

        DB::table('base_membership_roles')->insert([
            'membership_id' => $membership,
            'role_id' => $roleId,
        ]);

        if ($moduleAccess) {
            $permissions[] = ModuleLifecycle::permission('afree_billing');
        }

        foreach (array_unique($permissions) as $permCode) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $permCode]);
            $permissionId = DB::table('base_permissions')->where('code', $permCode)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        return $user;
    }

    protected function declarePermission(string $code): void
    {
        DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
    }

    protected function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }

    protected function createCustomer(
        string $organizationId,
        string $name = 'École Les Flamboyants',
        bool $active = true,
    ): string {
        $id = (string) Str::uuid();
        $reference = 'CLI-'.strtoupper(Str::random(6));

        DB::table('partners_partners')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'reference' => $reference,
            'kind' => 'company',
            'name' => $name,
            'is_customer' => true,
            'is_supplier' => false,
            'status' => $active ? 'active' : 'archived',
            'archived_at' => $active ? null : now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param array<string, mixed> $overrides */
    protected function createInvoice(
        string $organizationId,
        string $customerId,
        array $overrides = [],
    ): BillingInvoice {
        $customer = DB::table('partners_partners')
            ->where('organization_id', $organizationId)
            ->where('id', $customerId)
            ->first();

        $total = (int) ($overrides['total_amount'] ?? 50000);
        $paid = (int) ($overrides['paid_amount'] ?? 0);
        $credit = (int) ($overrides['credit_note_amount'] ?? 0);
        $balance = (int) ($overrides['balance_amount'] ?? max(0, $total - $credit - $paid));

        return BillingInvoice::query()->create(array_merge([
            'id' => (string) Str::uuid7(),
            'organization_id' => $organizationId,
            'invoice_number' => 'FAC-'.strtoupper(Str::random(6)),
            'customer_id' => $customerId,
            'customer_name' => $customer->name ?? 'Client Test',
            'customer_reference' => $customer->reference ?? null,
            'source' => 'manual',
            'currency' => 'XAF',
            'status' => 'issued',
            'subtotal_amount' => $total,
            'tax_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => $paid,
            'credit_note_amount' => $credit,
            'balance_amount' => $balance,
            'issued_at' => now(),
            'due_date' => now()->addDays(15)->toDateString(),
            'paid_at' => null,
        ], $overrides));
    }
}
