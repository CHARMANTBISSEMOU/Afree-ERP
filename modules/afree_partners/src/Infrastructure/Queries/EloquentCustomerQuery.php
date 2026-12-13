<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Services\CustomerQuery;

/** Tâche E4 : lecture des clients pour les autres modules, toujours filtrée par organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur fournit cette classe quand on demande CustomerQuery.
 * - Opérateur ternaire : on renvoie null si la fiche est introuvable.
 */
final class EloquentCustomerQuery implements CustomerQuery
{
    use FindsPartners;

    public function findById(string $organizationId, string $id): ?CustomerSummary
    {
        $partner = $this->find($organizationId, $id, 'is_customer');

        return $partner === null ? null : SummaryMapper::customer($partner);
    }

    public function exists(string $organizationId, string $id): bool
    {
        return $this->find($organizationId, $id, 'is_customer') !== null;
    }

    public function requireActive(string $organizationId, string $id): CustomerSummary
    {
        return SummaryMapper::customer($this->findActive($organizationId, $id, 'is_customer'));
    }
}
