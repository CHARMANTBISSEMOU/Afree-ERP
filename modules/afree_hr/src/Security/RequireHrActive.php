<?php

declare(strict_types=1);

namespace Afree\Hr\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\HrServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireHrActive
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->attributes->get('organization_id');
        abort_unless(is_string($organization) && $organization !== '', 403);
        $entries = $this->modules->entries($organization);
        abort_unless(($entries[HrServiceProvider::MODULE_ID]['state'] ?? null) === 'active', 404);

        return $next($request);
    }
}
