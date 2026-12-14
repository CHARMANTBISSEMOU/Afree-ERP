<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Factories;

use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique de contacts fictifs pour les tests et la démonstration (tâche B2).
 *
 * @extends Factory<Contact>
 *
 * Concepts POO / PHP utilisés :
 * - Patron fabrique (Factory) : génère des objets Contact cohérents avec leur partenaire et organisation.
 * - États fluides (forPartner, primary) : composent facilement les scénarios de test.
 */
final class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'organization_id' => static fn (array $attributes): string => $attributes['organization_id'] ?? Partner::factory()->create()->organization_id,
            'partner_id' => Partner::factory(),
            'full_name' => fake()->name(),
            'job_title' => fake()->jobTitle(),
            'email' => fake()->safeEmail(),
            'phone' => '+237 6 '.fake()->numerify('## ## ## ##'),
            'is_primary' => false,
        ];
    }

    public function forPartner(Partner $partner): self
    {
        return $this->state([
            'organization_id' => $partner->organization_id,
            'partner_id' => $partner->id,
        ]);
    }

    public function primary(): self
    {
        return $this->state(['is_primary' => true]);
    }
}
