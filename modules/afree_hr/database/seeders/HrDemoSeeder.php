<?php

declare(strict_types=1);
namespace Afree\Hr\Database\Seeders;
use Afree\Hr\Infrastructure\Models\Contract;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Afree\Hr\Infrastructure\Models\LeaveBalance;
use Afree\Hr\Infrastructure\Models\LeaveType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
final class HrDemoSeeder extends Seeder {
 public function run(): void { $org=(string)config('hr.demo_organization_id', '00000000-0000-4000-8000-000000000001'); $positions=[]; foreach([['DEV','Développeur'],['HR','Responsable RH'],['ACC','Comptable']] as [$code,$title]) { $positions[$code]=JobPosition::firstOrCreate(['organization_id'=>$org,'code'=>$code],['title'=>$title,'active'=>true]); } $leaveType=LeaveType::firstOrCreate(['organization_id'=>$org,'code'=>'ANNUAL'],['name'=>'Congé annuel','is_paid'=>true,'annual_days'=>25,'requires_approval'=>true,'status'=>'active']); for($i=1;$i<=5;$i++){ $employee=Employee::firstOrCreate(['organization_id'=>$org,'employee_number'=>sprintf('DEMO-%03d',$i)],['first_name'=>fake()->firstName(),'last_name'=>fake()->lastName(),'email'=>sprintf('demo.employee.%d@example.test',$i),'hire_date'=>now()->subMonths($i)->toDateString(),'job_position_id'=>$positions[array_rand($positions)]->id,'status'=>Employee::STATUS_ACTIVE]); Contract::firstOrCreate(['organization_id'=>$org,'contract_number'=>sprintf('DEMO-CTR-%03d',$i)],['employee_id'=>$employee->id,'contract_type'=>'fixed_term','start_date'=>$employee->hire_date,'status'=>Contract::STATUS_ACTIVE,'currency'=>'XAF']); LeaveBalance::firstOrCreate(['organization_id'=>$org,'employee_id'=>$employee->id,'leave_type_id'=>$leaveType->id,'year'=>now()->year],['available_days'=>25,'pending_days'=>0]); } }
}
