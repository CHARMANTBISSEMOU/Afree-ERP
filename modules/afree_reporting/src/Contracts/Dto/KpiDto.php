<?php

declare(strict_types=1);

namespace Afree\Reporting\Contracts\Dto;

final readonly class KpiDto
{
    public function __construct(
        public string $key,
        public string $label,
        public int|float|null $value,
        public string $unit = '',
        public ?string $description = null,
    ) {
    }
}