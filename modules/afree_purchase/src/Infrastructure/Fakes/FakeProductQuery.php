<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Fakes;

use Afree\Purchase\Contracts\Dto\ProductRecord;
use Afree\Purchase\Contracts\Services\ProductQuery;

final class FakeProductQuery implements ProductQuery
{
    /**
     * @var array<string, array<string, ProductRecord>>
     */
    private array  = [];

    public function seed(string , ProductRecord ): void
    {
        ->productsByOrg[][->id] = ;
    }

    public function findById(string , string ): ?ProductRecord
    {
        return ->productsByOrg[][] ?? null;
    }

    public function search(string , ?string  = null): array
    {
         = array_values(->productsByOrg[] ?? []);
         =  !== null ? mb_strtolower(trim()) : '';

        if ( === '') {
            return ;
        }

        return array_values(array_filter(
            ,
            static fn (ProductRecord ): bool => str_contains(mb_strtolower(->sku), )
                || str_contains(mb_strtolower(->label), )
                || str_contains(mb_strtolower(->id), )
        ));
    }
}