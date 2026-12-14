<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Http\Requests\StoreEmployeeRequest;
use Afree\Hr\Http\Requests\UpdateEmployeeRequest;
use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmployeeAccountValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_forms_accept_only_active_members_of_the_current_organization(): void
    {
        $org = (string) Str::uuid();
        $other = (string) Str::uuid();
        foreach ([$org, $other] as $id) {
            DB::table('base_organizations')->insert(['id' => $id, 'key' => $id]);
        }
        $employee = Employee::factory()->create(['organization_id' => $org]);
        $active = User::factory()->create();
        $inactive = User::factory()->create();
        $foreign = User::factory()->create();
        DB::table('base_memberships')->insert([
            ['organization_id' => $org, 'user_id' => $active->id, 'active' => true],
            ['organization_id' => $org, 'user_id' => $inactive->id, 'active' => false],
            ['organization_id' => $other, 'user_id' => $foreign->id, 'active' => true],
        ]);

        $route = (new Route('PUT', 'employees/{employee}', static fn () => null))
            ->bind(Request::create('/employees/'.$employee->id, 'PUT'));

        foreach ([new StoreEmployeeRequest, new UpdateEmployeeRequest] as $form) {
            $form->attributes->set('organization_id', $org);
            $form->setRouteResolver(static fn () => $route);
            $rule = ['user_id' => $form->rules()['user_id']];
            self::assertTrue(Validator::make(['user_id' => $active->id], $rule)->passes());
            self::assertTrue(Validator::make(['user_id' => $inactive->id], $rule)->fails());
            self::assertTrue(Validator::make(['user_id' => $foreign->id], $rule)->fails());
            self::assertTrue(Validator::make(['user_id' => null], $rule)->passes());
        }
    }
}
