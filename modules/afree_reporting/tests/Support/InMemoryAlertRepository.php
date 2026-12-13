<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Support;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;

/** Faux dépôt pour les tests unitaires : même comportement de déduplication, sans base de données. */
final class InMemoryAlertRepository implements AlertRepository
{
    /** @var array<string, AlertCandidate> alertes actives */
    public array $stored = [];

    /** @var list<AlertCandidate> alertes clôturées */
    public array $closed = [];

    public function createIfAbsent(AlertCandidate $candidate): bool
    {
        $key = $candidate->organizationId.'|'.$candidate->dedupKey();
        if (isset($this->stored[$key])) {
            return false;
        }
        $this->stored[$key] = $candidate;

        return true;
    }

    public function close(string $organizationId, string $ruleCode, string $sourceId): bool
    {
        $key = $organizationId.'|'.AlertCandidate::keyFor($ruleCode, $sourceId);
        if (! isset($this->stored[$key])) {
            return false;
        }
        $this->closed[] = $this->stored[$key];
        unset($this->stored[$key]);

        return true;
    }
}