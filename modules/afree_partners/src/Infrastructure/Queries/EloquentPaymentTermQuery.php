<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\PaymentTermSummary;
use Afree\Partners\Contracts\Services\PaymentTermQuery;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Illuminate\Support\Str;

/**
 * Tâche E4 : lecture des conditions de paiement, toujours filtrée par organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur fournit cette classe quand on demande PaymentTermQuery.
 * - Portées Eloquent (forOrganization, active) : les filtres sont écrits une seule fois dans le modèle.
 */
final class EloquentPaymentTermQuery implements PaymentTermQuery
{
    public function findById(string $organizationId, string $id): ?PaymentTermSummary
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($id)) {
            return null;
        }

        return PaymentTerm::query()->forOrganization($organizationId)->find($id)?->toSummary();
    }

    public function listActive(string $organizationId): array
    {
        return PaymentTerm::query()
            ->forOrganization($organizationId)
            ->active()
            ->orderBy('days')
            ->orderBy('code')
            ->get()
            ->map(fn (PaymentTerm $term): PaymentTermSummary => $term->toSummary())
            ->values()
            ->all();
    }
}
