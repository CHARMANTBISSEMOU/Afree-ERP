<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Support;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Afree\Reporting\Domain\Alert\AlertSummary;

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

    public function listActive(string $organizationId, ?string $ruleCode = null): array
    {
        $alerts = [];
        foreach (array_reverse($this->stored, true) as $key => $candidate) {
            if ($candidate->organizationId !== $organizationId) {
                continue;
            }
            if ($ruleCode !== null && $candidate->ruleCode !== $ruleCode) {
                continue;
            }
            $alerts[] = new AlertSummary(
                $key,
                $candidate->ruleCode,
                $candidate->sourceId,
                $candidate->message,
                'open',
                new \DateTimeImmutable(),
            );
        }

        return $alerts;
    }
}