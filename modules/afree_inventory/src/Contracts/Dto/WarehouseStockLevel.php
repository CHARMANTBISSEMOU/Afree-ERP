<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

final readonly class WarehouseStockLevel
{
    public function __construct(
        public string $warehouseId,
        public string $warehouseCode,
        public string $warehouseName,
        public string $productId,
        public string $physicalQuantity,
        public string $reservedQuantity,
        public string $availableQuantity,
        public ?string $expectedQuantity,
        public ?string $alertThreshold,
        public bool $lowStock,
    ) {}
}
