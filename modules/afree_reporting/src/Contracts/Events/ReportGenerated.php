<?php

declare(strict_types=1);

namespace Afree\Reporting\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Événement public émis lorsqu'un rapport est exécuté ou exporté (cahier des charges §6).
 *
 * Concepts POO / PHP utilisés :
 * - ShouldDispatchAfterCommit : garantit que l'événement n'est émis que si la transaction en base réussit.
 * - Propriétés readonly : garantissent que les informations de l'événement ne sont jamais modifiées après création.
 */
final class ReportGenerated implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    /** @param array<string, mixed> $filters */
    public function __construct(
        public readonly string $runId,
        public readonly string $organizationId,
        public readonly string $reportCode,
        public readonly string $format,
        public readonly int $requestedBy,
        public readonly array $filters,
        public readonly string $sourceStatus,
        public readonly int $rowCount,
        public readonly string $generatedAt,
    ) {}
}
