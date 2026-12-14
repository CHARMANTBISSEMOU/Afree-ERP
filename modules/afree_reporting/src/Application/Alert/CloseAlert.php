<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Reporting\Domain\Alert\AlertRepository;

/** Cas d'usage : clôturer l'alerte active d'une règle pour une source, afin qu'une nouvelle rupture puisse en créer une autre. */
final class CloseAlert
{
    public function __construct(private readonly AlertRepository $alerts) {}

    /** Retourne true si une alerte active a été clôturée, false s'il n'y en avait pas. */
    public function handle(string $organizationId, string $ruleCode, string $sourceId): bool
    {
        return $this->alerts->close($organizationId, $ruleCode, $sourceId);
    }
}