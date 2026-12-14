<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

use DateTimeImmutable;

final readonly class StockReservation
{
    public function __construct(
        public string $id,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
        public string $status,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->productId,
            'warehouse_id' => $this->warehouseId,
            'quantity' => $this->quantity,
            'source_reference' => $this->sourceReference,
            'status' => $this->status,
            'created_at' => $this->createdAt->format(DATE_ATOM),
            'updated_at' => $this->updatedAt->format(DATE_ATOM),
        ];
    }
}
