<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Services\PriceResolver;
use DateTimeImmutable;

/** Double de test local : respecte les règles du contrat (organisation, archivé). */
final class FakePrices implements PriceResolver
{
    /** @var array<string, ApplicablePrice> */
    public array $items = [];

    public function resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice
    {
        return $this->items[$organizationId.'/'.$productId] ?? null;
    }
}
