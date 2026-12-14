<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Events;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
final readonly class ProductPriceChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public string $organizationId, public string $productId) {}
}
