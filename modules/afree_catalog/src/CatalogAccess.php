<?php
declare(strict_types=1);
namespace Afree\Catalog;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CatalogAccess
{
    public function __construct(private OrganizationContext $organizations, private ModuleLifecycle $modules) {}

    public function handle(Request $request, Closure $next): Response
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless(($this->modules->entries($org)['afree_catalog']['state'] ?? null) === 'active', 404);
        abort_unless($this->organizations->permits((int)$request->user()->id, $org, ModuleLifecycle::permission('afree_catalog')), 403);
        return $next($request);
    }

    public function allows(Request $request, string $permission): bool
    {
        return $this->organizations->permits((int)$request->user()->id, $request->attributes->get('organization_id'), 'catalog.'.$permission);
    }
}
