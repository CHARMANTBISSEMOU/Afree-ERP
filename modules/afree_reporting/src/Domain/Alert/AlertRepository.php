<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

interface AlertRepository
{
    /** Enregistre l'alerte si aucune alerte avec la même clé n'existe. Retourne true si elle a été créée. */
    public function createIfAbsent(AlertCandidate $candidate): bool;
}
