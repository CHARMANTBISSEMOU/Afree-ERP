<?php

declare(strict_types=1);

namespace Afree\Billing\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\BillingServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuse l'accès si le module n'est pas actif pour l'entreprise en cours. */
final class RequireBillingActive
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->attributes->get('organization_id');
        abort_unless(is_string($organization) && $organization !== '', 403);
        $entries = $this->modules->entries($organization);
        abort_unless(($entries[BillingServiceProvider::MODULE_ID]['state'] ?? null) === 'active', 404);

        return $next($request);
    }
}