<?php

declare(strict_types=1);

namespace Afree\Purchase\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Purchase\PurchaseServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie l'état actif du module Achats (et de ses dépendances) ainsi que le droit d'accès au module.
 */
final class EnsurePurchaseActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $organizations,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId) && $organizationId !== '', 403);

        abort_unless($this->isModuleActive($organizationId, PurchaseServiceProvider::MODULE_ID), 404);

        abort_unless(
            $this->organizations->permits(
                (int) $request->user()->id,
                $organizationId,
                ModuleLifecycle::permission(PurchaseServiceProvider::MODULE_ID),
            ),
            403
        );

        return $next($request);
    }

    private function isModuleActive(string $organizationId, string $moduleId): bool
    {
        $entries = $this->modules->entries($organizationId);
        if (isset($entries[$moduleId]['state'])) {
            return $entries[$moduleId]['state'] === 'active';
        }

        $state = DB::table('base_module_installations')
            ->where('organization_id', $organizationId)
            ->where('module_id', $moduleId)
            ->value('state');

        return $state === 'active';
    }
}
