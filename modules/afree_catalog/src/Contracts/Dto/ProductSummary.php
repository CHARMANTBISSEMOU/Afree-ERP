<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Dto;
final readonly class ProductSummary
{
    public function __construct(public string $id, public string $sku, public string $name, public string $type, public string $unitId, public ?string $barcode, public bool $archived) {}
    public function isStockable(): bool { return $this->type === 'stockable' || $this->type === 'consumable'; }
}
