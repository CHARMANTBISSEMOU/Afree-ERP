<?php

declare(strict_types=1);

namespace Afree\Inventory\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Inventory\InventoryServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureInventoryActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $organizations,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId) && $organizationId !== '', 403);

        abort_unless($this->isModuleActive($organizationId, InventoryServiceProvider::MODULE_ID), 404);
        abort_unless($this->isModuleActive($organizationId, 'afree_catalog'), 404);

        abort_unless(
            $this->organizations->permits(
                (int) $request->user()->id,
                $organizationId,
                ModuleLifecycle::permission(InventoryServiceProvider::MODULE_ID),
            ) || $this->organizations->permits(
                (int) $request->user()->id,
                $organizationId,
                ModuleLifecycle::permission('afree_stock'),
            ),
            403
        );

        return $next($request);
    }

    private function isModuleActive(string $organizationId, string $moduleId): bool
    {
        return in_array($moduleId, $this->modules->activeModuleIds($organizationId), true);
    }
}
