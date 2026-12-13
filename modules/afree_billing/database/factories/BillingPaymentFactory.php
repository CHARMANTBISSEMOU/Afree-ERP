<?php

declare(strict_types=1);

namespace Afree\Billing\Database\Factories;

use Afree\Billing\Infrastructure\Models\BillingPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<BillingPayment> */
final class BillingPaymentFactory extends Factory
{
    protected $model = BillingPayment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $amount = 20000;

        return [
            'id' => (string) Str::uuid7(),
            'organization_id' => (string) Str::uuid(),
            'customer_id' => (string) Str::uuid(),
            'customer_name' => $this->faker->company(),
            'customer_reference' => 'CLI-001',
            'method_code' => 'cash',
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'allocated_amount' => 0,
            'unallocated_amount' => $amount,
            'currency' => 'XAF',
            'reference' => null,
            'idempotency_key' => 'seed-'.Str::uuid7(),
        ];
    }
}
