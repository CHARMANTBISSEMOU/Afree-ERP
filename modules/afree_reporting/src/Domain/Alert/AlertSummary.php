<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

/** Une alerte telle qu'elle est montrée aux écrans (lecture seule). */
final readonly class AlertSummary
{
    public function __construct(
        public string $id,
        public string $ruleCode,
        public string $sourceId,
        public string $message,
        public string $status,
        public \DateTimeImmutable $createdAt,
    ) {}
}