<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Support;

use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;

/** Faux dépôt de réglages pour les tests unitaires : aucun accès à la base. */
final class InMemoryAlertRuleSettingRepository implements AlertRuleSettingRepository
{
    /** @var array<string, AlertRuleSetting> */
    private array $settings = [];

    public function find(string $organizationId, string $code): ?AlertRuleSetting
    {
        return $this->settings[$organizationId.'|'.$code] ?? null;
    }

    public function save(AlertRuleSetting $setting): void
    {
        $this->settings[$setting->organizationId.'|'.$setting->code] = $setting;
    }

    public function allFor(string $organizationId): array
    {
        $found = [];
        foreach ($this->settings as $setting) {
            if ($setting->organizationId === $organizationId) {
                $found[] = $setting;
            }
        }
        usort($found, static fn (AlertRuleSetting $a, AlertRuleSetting $b): int => strcmp($a->code, $b->code));

        return $found;
    }
}
