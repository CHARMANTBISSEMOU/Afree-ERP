<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Infrastructure\Models\BillingPaymentMethod;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EnsureDefaultPaymentMethods
{
    /** @return Collection<int, BillingPaymentMethod> */
    public function handle(string $organizationId): Collection
    {
        $defaults = config('billing.default_payment_methods', [
            ['code' => 'cash', 'label' => 'Espèces', 'requires_reference' => false, 'sort_order' => 10],
            ['code' => 'bank_transfer', 'label' => 'Virement bancaire', 'requires_reference' => true, 'sort_order' => 20],
            ['code' => 'check', 'label' => 'Chèque', 'requires_reference' => true, 'sort_order' => 30],
            ['code' => 'mobile_money', 'label' => 'Mobile Money', 'requires_reference' => true, 'sort_order' => 40],
        ]);

        $now = now();
        foreach ($defaults as $method) {
            DB::table('billing_payment_methods')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'code' => (string) $method['code'],
                'label' => (string) $method['label'],
                'active' => true,
                'requires_reference' => (bool) ($method['requires_reference'] ?? false),
                'sort_order' => (int) ($method['sort_order'] ?? 10),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return BillingPaymentMethod::query()
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();
    }
}
