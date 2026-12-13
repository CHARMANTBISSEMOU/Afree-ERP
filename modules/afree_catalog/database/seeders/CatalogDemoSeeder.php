<?php
declare(strict_types=1);
namespace Afree\Catalog\Database\Seeders;

use Afree\Catalog\Database\Factories\ProductFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CatalogDemoSeeder extends Seeder
{
    public function run(string $organizationId): void
    {
        if (!app()->environment('local', 'testing') || !Str::isUuid($organizationId)) {
            throw new InvalidArgumentException('La démonstration exige une entreprise de recette locale.');
        }

        DB::transaction(function () use ($organizationId): void {
            $created = ['organization_id'=>$organizationId, 'created_at'=>now(), 'updated_at'=>now()];
            $unit = (string)Str::uuid();
            $list = (string)Str::uuid();
            $product = ProductFactory::sample($organizationId, $unit);
            DB::table('catalog_units')->insert(['id'=>$unit,'name'=>'Pièce démo','code'=>'DEMO-PC'] + $created);
            DB::table('catalog_price_lists')->insert(['id'=>$list,'name'=>'Volume démo','priority'=>1] + $created);
            DB::table('catalog_products')->insert($product + $created);
            DB::table('catalog_price_list_items')->insert([
                'id'=>(string)Str::uuid(), 'price_list_id'=>$list, 'product_id'=>$product['id'],
                'min_qty'=>'10.000', 'unit_price'=>'900.00', 'starts_on'=>'2026-12-01', 'ends_on'=>'2026-12-31',
            ] + $created);
        });
    }
}
