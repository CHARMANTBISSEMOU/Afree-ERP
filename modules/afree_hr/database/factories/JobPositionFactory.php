<?php

declare(strict_types=1);
namespace Afree\Hr\Database\Factories;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
/** @extends Factory<JobPosition> */
final class JobPositionFactory extends Factory {
 protected $model=JobPosition::class;
 public function definition(): array { return ['organization_id'=>(string)Str::uuid(),'code'=>strtoupper(fake()->unique()->bothify('POS-###')),'title'=>fake()->jobTitle(),'description'=>fake()->optional()->sentence(),'active'=>true]; }
}
