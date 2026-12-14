<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Factories;

use Afree\Partners\Domain\Referential\PartnerCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PartnerCategory> */
final class PartnerCategoryFactory extends Factory
{
    protected $model = PartnerCategory::class;

    public function definition(): array
    {
        return [
            'organization_id' => (string) Str::uuid(),
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }

    public function forOrganization(string $organizationId): self
    {
        return $this->state(['organization_id' => $organizationId]);
    }
}
