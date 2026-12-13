<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

interface AlertRuleSettingRepository
{
    public function find(string $organizationId, string $code): ?AlertRuleSetting;

    /** Crée ou met à jour le réglage de la règle pour l'organisation. */
    public function save(AlertRuleSetting $setting): void;

    /** @return list<AlertRuleSetting> */
    public function allFor(string $organizationId): array;
}
