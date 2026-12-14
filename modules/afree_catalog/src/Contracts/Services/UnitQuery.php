<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Services;
use Afree\Catalog\Contracts\Dto\UnitSummary;

interface UnitQuery
{
    public function findUnit(string $organizationId, string $unitId): ?UnitSummary;
}
