<?php

declare(strict_types=1);

namespace Afree\Billing\Database\Factories;

use Illuminate\Support\Str;

/** Fabrique de données de test pour les paiements clients manuels. */
final class BillingPaymentFactory
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function sample(string $organizationId, string $customerId, array $overrides = []): array
    {
        $amount = (int) ($overrides['amount'] ?? 20000);
        $allocated = (int) ($overrides['allocated_amount'] ?? 0);
        $now = now();

        return $overrides + [
            'id' => (string) Str::uuid7(),
            'organization_id' => $organizationId,
            'customer_id' => $customerId,
            'customer_name' => 'Client Démo',
            'customer_reference' => 'CLI-DEMO',
            'payment_method_id' => null,
            'method_code' => 'cash',
            'payment_date' => $now->toDateString(),
            'amount' => $amount,
            'allocated_amount' => $allocated,
            'unallocated_amount' => max(0, $amount - $allocated),
            'currency' => 'XAF',
            'reference' => null,
            'idempotency_key' => 'pay-'.Str::uuid7(),
            'notes' => null,
            'recorded_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
