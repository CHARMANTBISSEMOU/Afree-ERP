<?php

declare(strict_types=1);
namespace Afree\Hr\Database\Factories;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
/** @extends Factory<Employee> */
final class EmployeeFactory extends Factory {
 protected $model=Employee::class;
 public function definition(): array { return ['organization_id'=>(string)Str::uuid(),'employee_number'=>strtoupper(fake()->unique()->bothify('EMP-####')),'first_name'=>fake()->firstName(),'last_name'=>fake()->lastName(),'email'=>fake()->unique()->safeEmail(),'phone'=>fake()->phoneNumber(),'hire_date'=>fake()->date(),'status'=>Employee::STATUS_ACTIVE]; }
}
