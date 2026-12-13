<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\PartnerOption;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tâche E4 : recherche pour les listes de choix (nom, nom commercial ou référence).
 *
 * Concepts POO / PHP utilisés :
 * - Expression match : choisit la colonne du rôle et refuse toute autre valeur.
 * - Requête paramétrée (?) : le terme n'est jamais collé dans le SQL (pas d'injection).
 * - Échappement de LIKE : % et _ saisis par l'utilisateur sont cherchés tels quels.
 */
final class EloquentPartnerSearch implements PartnerSearch
{
    public function search(string $organizationId, string $term, string $role, int $limit = 20): array
    {
        $roleColumn = match ($role) {
            'customer' => 'is_customer',
            'supplier' => 'is_supplier',
        };
        // « ! » est le caractère d'échappement : il se comporte pareil sur SQLite et PostgreSQL.
        $pattern = '%'.strtr(mb_strtolower(trim($term)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return Partner::query()
            ->forOrganization($organizationId)
            ->where($roleColumn, true)
            ->where('status', PartnerStatus::Active)
            ->where(function (Builder $query) use ($pattern): void {
                foreach (['name', 'trade_name', 'reference'] as $column) {
                    $query->orWhereRaw("LOWER($column) LIKE ? ESCAPE '!'", [$pattern]);
                }
            })
            ->orderBy('name')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn (Partner $p): PartnerOption => new PartnerOption($p->id, $p->reference, $p->name, $p->is_customer, $p->is_supplier))
            ->values()
            ->all();
    }
}
