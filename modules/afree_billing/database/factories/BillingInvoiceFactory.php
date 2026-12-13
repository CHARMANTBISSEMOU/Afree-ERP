<?php

declare(strict_types=1);

namespace Afree\Billing\Database\Factories;

use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<BillingInvoice> */
final class BillingInvoiceFactory extends Factory
{
    protected $model = BillingInvoice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $total = 50000;

        return [
            'id' => (string) Str::uuid7(),
            'organization_id' => (string) Str::uuid(),
            'invoice_number' => 'FAC-'.date('Y').'-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'customer_id' => (string) Str::uuid(),
            'customer_name' => $this->faker->company(),
            'customer_reference' => 'CLI-'.str_pad((string) $this->faker->numberBetween(1, 999), 3, '0', STR_PAD_LEFT),
            'source' => 'manual',
            'currency' => 'XAF',
            'status' => 'issued',
            'subtotal_amount' => $total,
            'tax_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'credit_note_amount' => 0,
            'balance_amount' => $total,
            'issued_at' => now(),
            'due_date' => now()->addDays(15)->toDateString(),
            'paid_at' => null,
        ];
    }

    public function overdue(int $days = 10): self
    {
        return $this->state(fn (): array => [
            'due_date' => now()->subDays($days)->toDateString(),
        ]);
    }
}
