<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

/** Dernières commandes de ce partenaire au sein d’une seule organisation. */
interface SupplierOrderHistory
{
    /** @return list<array{id: string, reference: string, status: string, date: ?string, total: string, currency: string}>|null Null si l’historique n’est pas disponible. */
    public function listForSupplier(string $organizationId, string $supplierId, int $limit = 10): ?array;

    public function countForSupplier(string $organizationId, string $supplierId): int;
}
