<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class StockLevelLow implements ShouldDispatchAfterCommit
{
    public const NAME = 'inventory.stock.level_low';

    public function __construct(
        public string $organizationId,
        public string $productId,
        public string $warehouseId,
        public string $availableQuantity,
        public string $alertThreshold,
    ) {}
}
