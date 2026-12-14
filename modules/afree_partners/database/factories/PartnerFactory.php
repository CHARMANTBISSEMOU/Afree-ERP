<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Factories;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRules;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Partner>
 *
 * Concepts POO / PHP utilisés :
 * - Patron fabrique (factory) : crée des fiches de test valides en une ligne (Partner::factory()->supplier()->create()).
 * - Génériques en commentaire (@extends Factory<Partner>) : PHP n'a pas de génériques ; l'annotation renseigne l'éditeur et PHPStan.
 * - Interface fluide : chaque méthode d'état (supplier(), archived()) renvoie un nouvel objet, ce qui permet d'enchaîner les appels.
 */
final class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    public function definition(): array
    {
        return [
            'organization_id' => (string) Str::uuid(),
            'reference' => PartnerRules::formatReference('CLI', (int) now()->year, fake()->unique()->numberBetween(1, 9999)),
            'kind' => 'company',
            'name' => fake()->company(),
            'is_customer' => true,
            'is_supplier' => false,
            'tax_id' => null,
            'email' => fake()->safeEmail(),
            'status' => 'active',
        ];
    }

    public function forOrganization(string $organizationId): self
    {
        return $this->state(['organization_id' => $organizationId]);
    }

    public function supplier(): self
    {
        return $this->state(fn () => [
            'is_customer' => false,
            'is_supplier' => true,
            'reference' => PartnerRules::formatReference('FRN', (int) now()->year, fake()->unique()->numberBetween(1, 9999)),
        ]);
    }

    public function both(): self
    {
        return $this->state(['is_customer' => true, 'is_supplier' => true]);
    }

    public function archived(): self
    {
        return $this->state(['status' => 'archived', 'archived_at' => now()]);
    }
}
