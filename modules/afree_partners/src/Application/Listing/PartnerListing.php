<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Listing;

use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Requête partagée par l'annuaire web et son endpoint REST.
 *
 * Concepts POO / PHP utilisés :
 * - Responsabilité unique : centralise les filtres, le tri et la pagination des deux points d'entrée.
 * - Composition : s'appuie sur le modèle `Partner` et renvoie un contrat de pagination Laravel.
 * - Encapsulation : la liste blanche `SORTS` empêche un champ de tri arbitraire.
 */
final class PartnerListing
{
    private const SORTS = ['name', 'reference', 'status', 'created_at'];

    /** @param array<string, mixed> $filters */
    public function paginate(string $organizationId, string $role, array $filters = []): LengthAwarePaginator
    {
        abort_unless(in_array($role, ['customer', 'supplier'], true), 404);

        $query = Partner::query()->forOrganization($organizationId)->where('is_'.$role, true);
        $status = $filters['status'] ?? $filters['state'] ?? 'active';
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (($filters['category_id'] ?? '') !== '') {
            $query->where('category_id', $filters['category_id']);
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            // Le caractère ! neutralise les jokers saisis ; la recherche reste littérale et paramétrée.
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $builder) use ($pattern): void {
                foreach (['name', 'trade_name', 'reference', 'tax_id', 'email', 'phone'] as $column) {
                    $builder->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        $sort = in_array($filters['sort'] ?? 'name', self::SORTS, true) ? ($filters['sort'] ?? 'name') : 'name';
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sort, $direction)->orderBy('id')
            ->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 15))))
            ->withQueryString();
    }
}
