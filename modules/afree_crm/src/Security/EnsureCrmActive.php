<?php

declare(strict_types=1);

namespace Afree\Crm\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCrmActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $organizations,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);
        abort_unless(($this->modules->entries($organizationId)['afree_crm']['state'] ?? null) === 'active', 404);
        abort_unless($this->organizations->permits(
            (int) $request->user()->id,
            $organizationId,
            ModuleLifecycle::permission('afree_crm'),
        ), 403);

        return $next($request);
    }
}
