<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

final readonly class WarehouseSummary
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public ?string $location,
        public string $status,
        public bool $isDefault,
        public int $selectionPriority,
        public ?string $selectionNotes = null,
    ) {}

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
