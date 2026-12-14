<?php

declare(strict_types=1);

namespace Afree\Sales\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Sales\SalesServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Module inactif : 404. Sans droit d'accès au module : 403. À placer après RequireActiveOrganization. */
final class EnsureSalesActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);
        $state = $this->modules->entries($organizationId)[SalesServiceProvider::MODULE_ID]['state'] ?? null;
        abort_unless($state === 'active', 404);
        $permission = ModuleLifecycle::permission(SalesServiceProvider::MODULE_ID);
        abort_unless($this->context->permits((int) $request->user()->id, $organizationId, $permission), 403);

        return $next($request);
    }
}
