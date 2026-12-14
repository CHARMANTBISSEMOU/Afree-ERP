<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Alert;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Reporting\Application\Alert\ListActiveAlerts;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ActiveAlertController
{
    public function __invoke(Request $request, ModuleLifecycle $modules, OrganizationContext $context, ListActiveAlerts $alerts): View
    {
        $organizationId = $request->attributes->get('organization_id');
        $module = ReportingServiceProvider::CATALOG_ID;
        abort_unless(in_array($module, $modules->activeModuleIds($organizationId), true), 404);
        abort_unless($context->permits((int) $request->user()->getAuthIdentifier(), $organizationId, ModuleLifecycle::permission($module)), 403);

        return view('reporting::alerts', ['alerts' => $alerts->handle($organizationId)]);
    }
}
