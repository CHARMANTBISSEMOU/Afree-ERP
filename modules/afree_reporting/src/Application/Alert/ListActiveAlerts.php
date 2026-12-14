<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertSummary;

/** Cas d'usage : lister les alertes actives d'une organisation (par exemple pour la carte « stock bas »). */
final class ListActiveAlerts
{
    public function __construct(private readonly AlertRepository $alerts) {}

    /** @return list<AlertSummary> */
    public function handle(string $organizationId, ?string $ruleCode = null): array
    {
        return $this->alerts->listActive($organizationId, $ruleCode);
    }
}