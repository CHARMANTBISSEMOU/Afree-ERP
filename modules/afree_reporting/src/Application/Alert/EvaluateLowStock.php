<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Domain\Alert\LowStockRule;

/**
 * Cas d'usage : un niveau de stock est connu, on regarde s'il faut créer une alerte.
 * C'est ce que l'écouteur d'événement du module Stocks appellera.
 */
final class EvaluateLowStock
{
    public function __construct(
        private readonly AlertRuleSettingRepository $settings,
        private readonly AlertRepository $alerts,
    ) {}

    /** Retourne true si une nouvelle alerte a été créée. */
    public function handle(
        string $organizationId,
        string $productId,
        string $productName,
        string $available,
        ?string $warehouseId = null,
        ?string $inventoryThreshold = null,
    ): bool {
        $setting = $this->settings->find($organizationId, LowStockRule::CODE)
            ?? AlertRuleSetting::defaultFor($organizationId, LowStockRule::CODE);

        if (! $setting->isActive) {
            return false;
        }

        $threshold = $setting->threshold ?? AlertRuleSetting::DEFAULT_LOW_STOCK_THRESHOLD;
        if ($inventoryThreshold !== null && bccomp($inventoryThreshold, $threshold, 3) < 0) {
            $threshold = $inventoryThreshold;
        }

        $candidate = (new LowStockRule())->evaluate(
            $organizationId,
            $productId,
            $productName,
            $available,
            $threshold,
            $warehouseId,
        );

        return $candidate !== null && $this->alerts->createIfAbsent($candidate);
    }
}
