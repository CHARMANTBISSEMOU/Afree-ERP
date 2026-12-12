<?php
declare(strict_types=1);
namespace Afree\Catalog\Database\Factories;

use Illuminate\Support\Str;

final class ProductFactory
{
    /** @return array<string, int|string|null> */
    public static function sample(string $org, string $unitId, array $attributes = []): array
    {
        return $attributes + [
            'id'=>(string)Str::uuid(), 'organization_id'=>$org, 'unit_id'=>$unitId,
            'sku'=>'DEMO-CAHIER', 'name'=>'Cahier de démonstration', 'type'=>'stockable',
            'barcode'=>'00010203', 'standard_price'=>'1000.00', 'currency'=>'XAF',
        ];
    }
}
