<?php

declare(strict_types=1);

namespace Afree\Billing\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\BillingServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ordre des contrôles aligné sur le socle :
 * - organisation absente -> 403
 * - module inactif -> 404 (ne révèle pas l'existence du module)
 * - permission d'accès au module absente -> 403
 */
final class EnsureBillingActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        $state = $this->modules->entries($organizationId)[BillingServiceProvider::MODULE_ID]['state'] ?? null;
        abort_unless($state === 'active', 404);

        $permission = ModuleLifecycle::permission(BillingServiceProvider::MODULE_ID);
        abort_unless($this->context->permits((int) $request->user()->id, $organizationId, $permission), 403);

        return $next($request);
    }
}
