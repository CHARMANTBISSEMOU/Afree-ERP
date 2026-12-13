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

    /** Clé de déduplication d'une règle et d'une source (sans l'organisation). */
    public static function keyFor(string $ruleCode, string $sourceId): string
    {
        return $ruleCode.':'.$sourceId;
    }

    /** Clé de déduplication : une seule alerte active par règle et par source, pour une organisation. */
    public function dedupKey(): string
    {
        return self::keyFor($this->ruleCode, $this->sourceId);
    }
}