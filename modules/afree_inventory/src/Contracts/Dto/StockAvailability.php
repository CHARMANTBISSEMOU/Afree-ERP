<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

final readonly class StockAvailability
{
    /**
     * @param list<WarehouseStockLevel> $warehouses
     */
    public function __construct(
        public string $organizationId,
        public string $productId,
        public string $sku,
        public string $productName,
        public string $unitCode,
        public bool $archived,
        public string $totalPhysical,
        public string $totalReserved,
        public string $totalAvailable,
        public ?string $totalExpected,
        public bool $lowStock,
        public array $warehouses,
    ) {}
}
