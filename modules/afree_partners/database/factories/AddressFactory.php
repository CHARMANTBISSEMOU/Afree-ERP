<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Factories;

use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique d'adresses fictives pour les tests et la démonstration (tâche B3).
 *
 * @extends Factory<Address>
 */
final class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'organization_id' => static fn (array $attributes): string => $attributes['organization_id'] ?? Partner::factory()->create()->organization_id,
            'partner_id' => Partner::factory(),
            'type' => 'billing',
            'line1' => fake()->streetAddress(),
            'line2' => null,
            'city' => fake()->city(),
            'region' => 'Littoral',
            'postal_code' => fake()->postcode(),
            'country' => 'CM',
            'is_default' => false,
        ];
    }

    public function forPartner(Partner $partner): self
    {
        return $this->state([
            'organization_id' => $partner->organization_id,
            'partner_id' => $partner->id,
        ]);
    }

    public function billing(): self
    {
        return $this->state(['type' => 'billing']);
    }

    public function shipping(): self
    {
        return $this->state(['type' => 'shipping']);
    }

    public function asDefault(): self
    {
        return $this->state(['is_default' => true]);
    }
}
