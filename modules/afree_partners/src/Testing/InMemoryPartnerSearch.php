<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\PartnerOption;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Services\PartnerSearch;

/**
 * Fausse recherche : le terme est cherché dans le nom, le nom commercial et la référence,
 * sans tenir compte des majuscules (mêmes colonnes et même limite de 100 que la vraie recherche).
 *
 * Concepts POO / PHP utilisés :
 * - array_filter puis array_map : on garde les fiches voulues, puis on les transforme en PartnerOption.
 * - Expression match : un rôle inconnu lève une erreur au lieu d'être ignoré.
 */
final class InMemoryPartnerSearch implements PartnerSearch
{
    public function __construct(private readonly InMemoryPartnerStore $store) {}

    public function search(string $organizationId, string $term, string $role, int $limit = 20): array
    {
        $property = match ($role) {
            'customer' => 'isCustomer',
            'supplier' => 'isSupplier',
        };
        $term = mb_strtolower(trim($term));

        $found = array_filter(
            $this->store->all($organizationId),
            static fn (InMemoryPartner $p): bool => $p->status === PartnerStatus::Active
                && $p->{$property}
                && (str_contains(mb_strtolower($p->name), $term)
                    || str_contains(mb_strtolower((string) $p->tradeName), $term)
                    || str_contains(mb_strtolower($p->reference), $term)),
        );
        usort($found, static fn (InMemoryPartner $a, InMemoryPartner $b): int => strcasecmp($a->name, $b->name));

        return array_map(
            static fn (InMemoryPartner $p): PartnerOption => new PartnerOption($p->id, $p->reference, $p->name, $p->isCustomer, $p->isSupplier),
            array_slice($found, 0, max(1, min($limit, 100))),
        );
    }
}
