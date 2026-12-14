<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Alert;

use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Réglages des règles d'alerte de l'organisation courante (réponses JSON). Contrôleur mince : les règles sont dans le domaine. */
final class NotificationRuleController
{
    public function __construct(private readonly AlertRuleSettingRepository $settings) {}

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->org($request);

        $saved = [];
        foreach ($this->settings->allFor($organizationId) as $setting) {
            $saved[$setting->code] = $setting;
        }

        $data = [];
        foreach (AlertRuleSetting::knownCodes() as $code) {
            $data[] = $this->present($saved[$code] ?? AlertRuleSetting::defaultFor($organizationId, $code), isset($saved[$code]));
        }

        return response()->json(['data' => $data]);
    }

    public function update(UpdateNotificationRuleRequest $request, string $code): JsonResponse
    {
        $organizationId = $this->org($request);
        $current = $this->settings->find($organizationId, $code) ?? AlertRuleSetting::defaultFor($organizationId, $code);
        $input = $request->validated();

        try {
            $updated = AlertRuleSetting::of(
                $organizationId,
                $code,
                array_key_exists('threshold', $input) ? ($input['threshold'] === null ? null : (string) $input['threshold']) : $current->threshold,
                array_key_exists('grace_days', $input) ? (int) $input['grace_days'] : $current->graceDays,
                array_key_exists('is_active', $input) ? (bool) $input['is_active'] : $current->isActive,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['code' => 'reporting.invalid_rule', 'message' => $e->getMessage()], 422);
        }

        $this->settings->save($updated);

        return response()->json(['data' => $this->present($updated, true)]);
    }

    /** @return array{code: string, threshold: ?string, grace_days: int, is_active: bool, is_default: bool} */
    private function present(AlertRuleSetting $setting, bool $saved): array
    {
        return [
            'code' => $setting->code,
            'threshold' => $setting->threshold,
            'grace_days' => $setting->graceDays,
            'is_active' => $setting->isActive,
            'is_default' => ! $saved,
        ];
    }

    /** Organisation courante, renseignée par RequireActiveOrganization. */
    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}
