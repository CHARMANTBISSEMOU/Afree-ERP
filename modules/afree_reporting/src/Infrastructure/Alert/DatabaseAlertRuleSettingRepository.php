<?php

declare(strict_types=1);

namespace Afree\Reporting\Infrastructure\Alert;

use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DatabaseAlertRuleSettingRepository implements AlertRuleSettingRepository
{
    public function find(string $organizationId, string $code): ?AlertRuleSetting
    {
        $row = DB::table('reporting_alert_rules')
            ->where('organization_id', $organizationId)
            ->where('code', $code)
            ->first();

        return $row === null ? null : $this->hydrate($row);
    }

    public function save(AlertRuleSetting $setting): void
    {
        $now = now();

        DB::table('reporting_alert_rules')->upsert(
            [[
                'id' => (string) Str::uuid(),
                'organization_id' => $setting->organizationId,
                'code' => $setting->code,
                'threshold' => $setting->threshold,
                'grace_days' => $setting->graceDays,
                'is_active' => $setting->isActive,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['organization_id', 'code'],
            ['threshold', 'grace_days', 'is_active', 'updated_at'],
        );
    }

    public function allFor(string $organizationId): array
    {
        $rows = DB::table('reporting_alert_rules')
            ->where('organization_id', $organizationId)
            ->orderBy('code')
            ->get();

        $settings = [];
        foreach ($rows as $row) {
            $settings[] = $this->hydrate($row);
        }

        return $settings;
    }

    private function hydrate(object $row): AlertRuleSetting
    {
        return AlertRuleSetting::of(
            (string) $row->organization_id,
            (string) $row->code,
            $row->threshold === null ? null : (string) $row->threshold,
            (int) $row->grace_days,
            (bool) $row->is_active,
        );
    }
}
