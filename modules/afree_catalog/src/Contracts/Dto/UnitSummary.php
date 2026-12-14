<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Dto;
final readonly class UnitSummary
{
    public function __construct(public string $id, public string $code, public string $name) {}
}
