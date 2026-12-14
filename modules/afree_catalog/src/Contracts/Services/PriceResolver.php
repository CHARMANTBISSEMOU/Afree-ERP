<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Services;
use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use DateTimeImmutable;

interface PriceResolver
{
    public function resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice;
}
