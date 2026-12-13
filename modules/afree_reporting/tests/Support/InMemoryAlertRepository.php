<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Support;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;

/** Faux dépôt pour les tests unitaires : même comportement de déduplication, sans base de données. */
final class InMemoryAlertRepository implements AlertRepository
{
    /** @var array<string, AlertCandidate> */
    public array $stored = [];

    public function createIfAbsent(AlertCandidate $candidate): bool
    {
        $key = $candidate->organizationId.'|'.$candidate->dedupKey();
        if (isset($this->stored[$key])) {
            return false;
        }
        $this->stored[$key] = $candidate;

        return true;
    }
}
