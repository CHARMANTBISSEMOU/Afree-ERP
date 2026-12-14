<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Domain\Alert\AlertRuleSettingRepository;
use Afree\Reporting\Domain\Alert\OverdueInvoiceRule;
use DateTimeImmutable;

/**
 * Cas d'usage : une facture est connue, on regarde s'il faut créer une alerte de retard.
 * C'est ce que l'écouteur d'événement de la Facturation (et le contrôle quotidien) appellera.
 */
final class EvaluateOverdueInvoice
{
    public function __construct(
        private readonly AlertRuleSettingRepository $settings,
        private readonly AlertRepository $alerts,
    ) {}

    /** Retourne true si une nouvelle alerte a été créée. */
    public function handle(
        string $organizationId,
        string $invoiceId,
        string $invoiceNumber,
        DateTimeImmutable $dueOn,
        string $balance,
        DateTimeImmutable $today,
    ): bool {
        $setting = $this->settings->find($organizationId, OverdueInvoiceRule::CODE)
            ?? AlertRuleSetting::defaultFor($organizationId, OverdueInvoiceRule::CODE);

        if (! $setting->isActive) {
            return false;
        }

        $candidate = (new OverdueInvoiceRule())->evaluate(
            $organizationId,
            $invoiceId,
            $invoiceNumber,
            $dueOn,
            $balance,
            $today,
            $setting->graceDays,
        );

        return $candidate !== null && $this->alerts->createIfAbsent($candidate);
    }
}
