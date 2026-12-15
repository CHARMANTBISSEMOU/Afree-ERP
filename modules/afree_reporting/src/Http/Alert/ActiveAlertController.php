<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Alert;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Reporting\Application\Alert\ListActiveAlerts;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Domain\Alert\LowStockRule;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ActiveAlertController
{
    public function __invoke(Request $request, ModuleLifecycle $modules, OrganizationContext $context, ListActiveAlerts $alerts, AlertRuleSettingRepository $settings): View
    {
        $organizationId = $this->requireReporting($request, $modules, $context);
        $canManage = $context->permits((int) $request->user()->getAuthIdentifier(), $organizationId, 'reporting.rule.manage');
        $rule = $canManage ? $this->lowStockRule($organizationId, $settings) : null;

        return view('reporting::alerts', ['alerts' => $alerts->handle($organizationId), 'lowStockRule' => $rule]);
    }

    public function updateLowStockThreshold(Request $request, ModuleLifecycle $modules, OrganizationContext $context, AlertRuleSettingRepository $settings): RedirectResponse
    {
        $organizationId = $this->requireReporting($request, $modules, $context);
        $threshold = $request->input('threshold');
        if (is_string($threshold)) {
            $request->merge(['threshold' => str_replace(',', '.', trim($threshold))]);
        }

        $data = $request->validate([
            'threshold' => ['required', 'string', 'regex:/\A[0-9]{1,11}(?:\.[0-9]{1,3})?\z/'],
        ], [
            'threshold.required' => 'Saisissez le seuil de stock global.',
            'threshold.regex' => 'Saisissez un nombre positif ou zéro, avec au plus trois décimales.',
        ]);

        $current = $this->lowStockRule($organizationId, $settings);
        $settings->save(AlertRuleSetting::of($organizationId, LowStockRule::CODE, $data['threshold'], $current->graceDays, $current->isActive));

        return redirect()->route('reporting.alerts.index')->with('module_status', 'Seuil de stock global enregistré.');
    }

    private function lowStockRule(string $organizationId, AlertRuleSettingRepository $settings): AlertRuleSetting
    {
        return $settings->find($organizationId, LowStockRule::CODE) ?? AlertRuleSetting::defaultFor($organizationId, LowStockRule::CODE);
    }

    private function requireReporting(Request $request, ModuleLifecycle $modules, OrganizationContext $context): string
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $module = ReportingServiceProvider::CATALOG_ID;
        abort_unless(in_array($module, $modules->activeModuleIds($organizationId), true), 404);
        abort_unless($context->permits((int) $request->user()->getAuthIdentifier(), $organizationId, ModuleLifecycle::permission($module)), 403);

        return $organizationId;
    }
}
