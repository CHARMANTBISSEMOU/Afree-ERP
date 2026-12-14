<?php

declare(strict_types=1);
namespace Afree\Hr\Tests\Feature;
use Afree\Hr\Infrastructure\Models\Contract;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
final class PersonnelSchemaTest extends TestCase {
 use RefreshDatabase;
 public function test_all_m1_tables_and_required_columns_exist():void { foreach(['hr_job_positions','hr_employees','hr_contracts','hr_sensitive_access_logs'] as $table) self::assertTrue(Schema::hasTable($table),$table); self::assertTrue(Schema::hasColumns('hr_employees',['organization_id','employee_number','status','user_id','job_position_id'])); self::assertTrue(Schema::hasColumns('hr_contracts',['organization_id','employee_id','contract_number','document_path'])); }
 public function test_employee_and_position_factories_create_fictional_tenant_scoped_records():void { $org=(string)Str::uuid(); $position=JobPosition::factory()->create(['organization_id'=>$org]); $employee=Employee::factory()->create(['organization_id'=>$org,'job_position_id'=>$position->id,'email'=>'fixture@example.test']); self::assertSame($org,$employee->organization_id); self::assertSame($position->id,$employee->position->id); }
 public function test_contract_factory_creates_employee_in_same_organization():void { $contract=Contract::factory()->create(); self::assertSame($contract->organization_id,$contract->employee->organization_id); }
 public function test_models_expose_expected_relations_and_status_values():void { self::assertSame('active',Employee::STATUS_ACTIVE); self::assertSame('terminated',Employee::STATUS_TERMINATED); self::assertSame('draft',Contract::STATUS_DRAFT); self::assertTrue(method_exists(Employee::class,'contracts')); self::assertTrue(method_exists(JobPosition::class,'employees')); }
}
