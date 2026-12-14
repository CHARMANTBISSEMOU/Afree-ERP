<?php

declare(strict_types=1);
namespace Afree\Hr\Database\Factories;
use Afree\Hr\Infrastructure\Models\Contract;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
/** @extends Factory<Contract> */
final class ContractFactory extends Factory {
 protected $model=Contract::class;
 public function definition(): array { $start=fake()->dateTimeBetween('-2 years','now'); $organization=(string)Str::uuid(); return ['organization_id'=>$organization,'employee_id'=>Employee::factory()->state(['organization_id'=>$organization]),'contract_number'=>strtoupper(fake()->unique()->bothify('CTR-#####')),'contract_type'=>'fixed_term','start_date'=>$start->format('Y-m-d'),'end_date'=>null,'salary'=>fake()->randomFloat(2,100000,1500000),'currency'=>'XAF','status'=>Contract::STATUS_DRAFT]; }
}
