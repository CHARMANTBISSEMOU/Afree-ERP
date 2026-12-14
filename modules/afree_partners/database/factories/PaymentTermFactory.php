<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Factories;

use Afree\Partners\Domain\Referential\PaymentTerm;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PaymentTerm> */
final class PaymentTermFactory extends Factory
{
    protected $model = PaymentTerm::class;

    public function definition(): array
    {
        return [
            'organization_id' => (string) Str::uuid(),
            'code' => strtoupper(fake()->unique()->lexify('TERM_????')),
            'label' => 'Paiement 30 jours',
            'days' => 30,
            'is_active' => true,
        ];
    }

    public function forOrganization(string $organizationId): self
    {
        return $this->state(['organization_id' => $organizationId]);
    }
}
