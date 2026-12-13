<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Contracts\Services\SupplierQuery;

/** Tâche E4 : lecture des fournisseurs pour les autres modules, toujours filtrée par organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur fournit cette classe quand on demande SupplierQuery.
 * - Opérateur ternaire : on renvoie null si la fiche est introuvable.
 */
final class EloquentSupplierQuery implements SupplierQuery
{
    use FindsPartners;

    public function findById(string $organizationId, string $id): ?SupplierSummary
    {
        $partner = $this->find($organizationId, $id, 'is_supplier');

        return $partner === null ? null : SummaryMapper::supplier($partner);
    }

    public function exists(string $organizationId, string $id): bool
    {
        return $this->find($organizationId, $id, 'is_supplier') !== null;
    }

    public function requireActive(string $organizationId, string $id): SupplierSummary
    {
        return SummaryMapper::supplier($this->findActive($organizationId, $id, 'is_supplier'));
    }
}
