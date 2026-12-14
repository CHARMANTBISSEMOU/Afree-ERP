<?php

declare(strict_types=1);

namespace Afree\Reporting\Contracts\Services;

interface KpiProvider
{
    /**
     * Fournit les indicateurs de performance du module.
     *
     * @return array<string, mixed>
     */
    public function getKpis(): array;
}