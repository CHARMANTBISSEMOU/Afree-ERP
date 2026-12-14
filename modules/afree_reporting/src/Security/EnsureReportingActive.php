<?php

declare(strict_types=1);

namespace Afree\Reporting\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que le module Pilotage est actif dans l'organisation courante (sinon 404),
 * puis que l'utilisateur possède la permission d'accès au module (sinon 403).
 */
final class EnsureReportingActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        $moduleIds = array_map('strval', config('reporting.module_ids', ['afree_reporting', 'afree_reports']));
        $entries = $this->modules->entries($organizationId);
        $activeModuleId = null;

        foreach ($moduleIds as $id) {
            if (($entries[$id]['state'] ?? null) === 'active') {
                $activeModuleId = $id;
                break;
            }
        }

        if ($activeModuleId === null) {
            $dbActive = DB::table('base_module_installations')
                ->where('organization_id', $organizationId)
                ->whereIn('module_id', $moduleIds)
                ->where('state', 'active')
                ->value('module_id');
            if (is_string($dbActive)) {
                $activeModuleId = $dbActive;
            }
        }

        abort_unless($activeModuleId !== null, 404);

        $userId = (int) $request->user()->id;
        $hasAccess = $this->context->permits($userId, $organizationId, ModuleLifecycle::permission($activeModuleId))
            || $this->context->permits($userId, $organizationId, ReportingGate::PERMISSION_REPORT_RUN)
            || $this->context->permits($userId, $organizationId, ReportingGate::PERMISSION_EXPORT_RUN);

        abort_unless($hasAccess, 403);

        return $next($request);
    }
}
