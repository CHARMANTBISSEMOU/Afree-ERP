<?php

declare(strict_types=1);

namespace Afree\Reporting\Contracts\Events;

use Afree\Reporting\Contracts\Dto\KpiDto;

final readonly class KpiReported
{
    public function __construct(
        public string $sourceModule,
        public KpiDto $kpi,
    ) {
    }
}