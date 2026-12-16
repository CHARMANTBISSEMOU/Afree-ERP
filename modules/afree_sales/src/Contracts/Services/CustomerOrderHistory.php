<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Services;

/** Dernières commandes de ce partenaire au sein d’une seule organisation. */
interface CustomerOrderHistory
{
    /** @return list<array{id: string, reference: string, status: string, date: ?string, total: string, currency: string}>|null Null si l’historique n’est pas disponible. */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 10): ?array;

    public function countForCustomer(string $organizationId, string $customerId): int;
}
