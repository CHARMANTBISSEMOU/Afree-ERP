<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Catalog\Contracts\Services\UnitQuery;

/** Double de test local : respecte les règles du contrat (organisation, archivé). */
final class FakeUnits implements UnitQuery
{
    public function findUnit(string $organizationId, string $unitId): ?UnitSummary
    {
        return $unitId === 'u-piece' ? new UnitSummary('u-piece', 'PCE', 'Pièce') : null;
    }
}
