<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

interface AlertRepository
{
    /** Enregistre l'alerte si aucune alerte active n'existe pour la même clé. Retourne true si elle a été créée. */
    public function createIfAbsent(AlertCandidate $candidate): bool;

    /** Clôture l'alerte active de cette règle et de cette source. Retourne false s'il n'y en avait aucune. */
    public function close(string $organizationId, string $ruleCode, string $sourceId): bool;

    /**
     * Alertes actives (ni clôturées) d'une organisation, les plus récentes d'abord.
     *
     * @return list<AlertSummary>
     */
    public function listActive(string $organizationId, ?string $ruleCode = null): array;
}