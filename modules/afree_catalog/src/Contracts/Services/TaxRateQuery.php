<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Services;
use Afree\Catalog\Contracts\Dto\TaxRateSummary;

interface TaxRateQuery
{
    public function findTaxRate(string $organizationId, string $taxRateId): ?TaxRateSummary;
}
