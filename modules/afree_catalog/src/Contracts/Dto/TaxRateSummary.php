<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Dto;
final readonly class TaxRateSummary
{
    public function __construct(public string $id, public string $name, public string $rate) {}
}
