<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\HrServiceProvider;
use Afree\Hr\Security\RequireHrActive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class ScaffoldTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_provider_and_config_load_from_the_repository_manifest(): void
    {
        self::assertArrayHasKey(HrServiceProvider::class, $this->app->getLoadedProviders());
        self::assertSame('hr_', config('hr.table_prefix'));
        self::assertTrue($this->app['router']->has('api.hr.employees.index'));
    }

    public function test_hr_guard_refuses_an_inactive_module(): void
    {
        $request = Request::create('/espace/afree_hr');
        $request->attributes->set('organization_id', (string) Str::uuid());

        $this->expectException(NotFoundHttpException::class);
        $this->app->make(RequireHrActive::class)->handle($request, static fn () => response('ne doit pas être appelé'));
    }
}
