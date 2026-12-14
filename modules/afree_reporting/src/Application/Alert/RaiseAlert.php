<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;

/** Cas d'usage : enregistrer l'alerte proposée par une règle, sans doublon. */
final class RaiseAlert
{
    public function __construct(private readonly AlertRepository $alerts) {}

    /** Retourne true si une nouvelle alerte a été créée, false s'il n'y avait rien à créer ou si elle existait déjà. */
    public function handle(?AlertCandidate $candidate): bool
    {
        if ($candidate === null) {
            return false;
        }

        return $this->alerts->createIfAbsent($candidate);
    }
}
