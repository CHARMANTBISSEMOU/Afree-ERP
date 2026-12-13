<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

/** Une alerte que la règle propose de créer (pas encore enregistrée). */
final readonly class AlertCandidate
{
    public function __construct(
        public string $ruleCode,
        public string $organizationId,
        public string $sourceId,
        public string $message,
    ) {}

    /** Clé de déduplication : une seule alerte par règle et par source, pour une organisation. */
    public function dedupKey(): string
    {
        return $this->ruleCode.':'.$this->sourceId;
    }
}
