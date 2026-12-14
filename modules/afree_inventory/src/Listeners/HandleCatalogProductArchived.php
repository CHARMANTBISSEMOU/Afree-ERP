<?php

declare(strict_types=1);

namespace Afree\Inventory\Listeners;

use Afree\Catalog\Contracts\Events\ProductArchived;
use Afree\Inventory\Infrastructure\Repositories\StockLevelStore;

final class HandleCatalogProductArchived
{
    public function __construct(private readonly StockLevelStore $store) {}

    public function handle(ProductArchived $event): void
    {
        $this->store->markProductArchived($event->organizationId, $event->productId);
    }
}
