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
    private array $suppliersByOrg = [];

    public function seed(string $organizationId, SupplierRecord $supplier): void
    {
        $this->suppliersByOrg[$organizationId][$supplier->id] = $supplier;
    }

    public function findById(string $organizationId, string $supplierId): ?SupplierRecord
    {
        return $this->suppliersByOrg[$organizationId][$supplierId] ?? null;
    }

    public function search(string $organizationId, ?string $query = null, bool $includeArchived = false): array
    {
        $items = array_values($this->suppliersByOrg[$organizationId] ?? []);
        $needle = $query !== null ? mb_strtolower(trim($query)) : '';

        $filtered = array_filter(
            $items,
            static function (SupplierRecord $supplier) use ($includeArchived, $needle): bool {
                if (!$includeArchived && $supplier->isArchived) {
                    return false;
                }

                if ($needle === '') {
                    return true;
                }

                return str_contains(mb_strtolower($supplier->label), $needle)
                    || str_contains(mb_strtolower($supplier->id), $needle);
            }
        );

        return array_values($filtered);
    }
}
