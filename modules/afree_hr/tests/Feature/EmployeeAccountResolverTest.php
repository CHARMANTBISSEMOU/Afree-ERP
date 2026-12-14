<?php

declare(strict_types=1);
namespace Afree\Hr\Tests\Feature;
use Afree\Hr\Contracts\Services\EmployeeAccountResolver;
use Afree\Hr\Contracts\Services\EmployeeQuery;
use Afree\Hr\Http\Controllers\Api\EmployeeController;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
final class EmployeeAccountResolverTest extends TestCase {
 use RefreshDatabase;
 public function test_resolver_returns_only_active_employee_for_active_membership():void { $org=(string)Str::uuid(); \Illuminate\Support\Facades\DB::table('base_organizations')->insert(['id'=>$org,'key'=>'hr-test-'.Str::random(8),'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $user=User::factory()->create(); $membership=\Illuminate\Support\Facades\DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org,'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $employee=Employee::factory()->create(['organization_id'=>$org,'user_id'=>$user->id]); $resolver=app(EmployeeAccountResolver::class); self::assertSame($employee->id,$resolver->findEmployeeIdByUserId((int)$user->id,$org)); \Illuminate\Support\Facades\DB::table('base_memberships')->where('id',$membership)->update(['active'=>false]); self::assertNull($resolver->findEmployeeIdByUserId((int)$user->id,$org)); self::assertDatabaseHas('hr_employees',['id'=>$employee->id,'organization_id'=>$org]); }
 public function test_self_read_permission_can_only_open_own_employee_record():void { $org=(string)Str::uuid(); \Illuminate\Support\Facades\DB::table('base_organizations')->insert(['id'=>$org,'key'=>'hr-self-'.Str::random(8),'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $user=User::factory()->create(); $membership=\Illuminate\Support\Facades\DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org,'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $role=\Illuminate\Support\Facades\DB::table('base_roles')->insertGetId(['code'=>'hr-self-reader']); $permission=\Illuminate\Support\Facades\DB::table('base_permissions')->insertGetId(['code'=>'hr.employee.read_self']); \Illuminate\Support\Facades\DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$role]); \Illuminate\Support\Facades\DB::table('base_role_permissions')->insert(['role_id'=>$role,'permission_id'=>$permission]); $own=Employee::factory()->create(['organization_id'=>$org,'user_id'=>$user->id]); $other=Employee::factory()->create(['organization_id'=>$org]); $request=Request::create('/api/v1/hr/employees/'.$own->id); $request->setUserResolver(fn()=>$user); $request->attributes->set('organization_id',$org); $controller=app(EmployeeController::class); $result=$controller->show($request,app(HrGate::class),$own->id); self::assertSame($own->id,$result->id); $this->expectException(HttpException::class); $controller->show($request,app(HrGate::class),$other->id); }
 public function test_employee_query_never_returns_a_record_from_another_organization():void { $orgA=(string)Str::uuid(); $orgB=(string)Str::uuid(); $employee=Employee::factory()->create(['organization_id'=>$orgB]); self::assertNull(app(EmployeeQuery::class)->find($orgA,$employee->id)); self::assertSame($employee->id,app(EmployeeQuery::class)->find($orgB,$employee->id)?->id); }
 public function test_resolver_never_returns_employee_from_another_organization():void { $orgA=(string)Str::uuid(); $orgB=(string)Str::uuid(); foreach([$orgA,$orgB] as $org) \Illuminate\Support\Facades\DB::table('base_organizations')->insert(['id'=>$org,'key'=>'hr-test-'.Str::random(8),'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $user=User::factory()->create(); \Illuminate\Support\Facades\DB::table('base_memberships')->insert(['user_id'=>$user->id,'organization_id'=>$orgA,'active'=>true,'created_at'=>now(),'updated_at'=>now()]); $employee=Employee::factory()->create(['organization_id'=>$orgB,'user_id'=>$user->id]); self::assertNull(app(EmployeeAccountResolver::class)->findEmployeeIdByUserId((int)$user->id,$orgA)); self::assertDatabaseHas('hr_employees',['id'=>$employee->id,'organization_id'=>$orgB]); }
}
