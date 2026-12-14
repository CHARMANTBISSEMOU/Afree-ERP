<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Fakes;

use Afree\Purchase\Contracts\Dto\SupplierRecord;
use Afree\Purchase\Contracts\Services\SupplierQuery;

final class FakeSupplierQuery implements SupplierQuery
{
    /**
     * @var array<string, array<string, SupplierRecord>>
     */
    private array  = [];

    public function seed(string , SupplierRecord ): void
    {
        ->suppliersByOrg[][->id] = ;
    }

    public function findById(string , string ): ?SupplierRecord
    {
        return ->suppliersByOrg[][] ?? null;
    }

    public function search(string , ?string  = null, bool  = false): array
    {
         = array_values(->suppliersByOrg[] ?? []);
         =  !== null ? mb_strtolower(trim()) : '';

         = array_filter(
            ,
            static function (SupplierRecord ) use (, ): bool {
                if (! && ->isArchived) {
                    return false;
                }

                if ( === '') {
                    return true;
                }

                return str_contains(mb_strtolower(->label), )
                    || str_contains(mb_strtolower(->id), );
            }
        );

        return array_values();
    }
}