<?php

declare(strict_types=1);

namespace Afree\Crm\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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

        $tables = $request->routeIs('crm.opportunities.*', 'crm.api.opportunities.*')
            ? ['crm_leads', 'crm_opportunities', 'crm_activities']
            : ['crm_leads'];

        if ($request->routeIs('crm.settings.email.*')) {
            $tables = ['crm_email_settings'];
        }
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                return $this->needsDatabaseUpdate($request);
            }
        }

        if ($request->routeIs('crm.leads.conversion', 'crm.leads.convert', 'crm.api.leads.convert')
            && ! Schema::hasColumns('crm_leads', ['converted_at', 'converted_by'])) {
            return $this->needsDatabaseUpdate($request);
        }

        return $next($request);
    }

    private function needsDatabaseUpdate(Request $request): Response
    {
        $title = 'Cette rubrique du CRM n’est pas encore disponible.';
        $detail = 'Une mise à jour de la base de données est nécessaire. Demandez à la personne qui administre Afree-ERP de l’appliquer, puis réessayez.';

        if ($request->expectsJson() || $request->routeIs('crm.api.*')) {
            return response()->json([
                'type' => 'about:blank',
                'title' => $title,
                'status' => 503,
                'detail' => $detail,
            ], 503, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
        }

        return response()->view('crm::indisponible', compact('title', 'detail'), 503)
            ->header('Cache-Control', 'no-store');
    }
}
