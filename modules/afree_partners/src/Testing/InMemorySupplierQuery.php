<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\SupplierQuery;

/**
 * Fausse lecture des fournisseurs, pour les tests.
 *
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le code testé dépend de SupplierQuery, il ne voit pas la différence avec le vrai service.
 * - Opérateur ?? avec throw : lève l'exception quand la valeur de gauche est null.
 */
final class InMemorySupplierQuery implements SupplierQuery
{
    public function __construct(private readonly InMemoryPartnerStore $store) {}

    public function findById(string $organizationId, string $id): ?SupplierSummary
    {
        $p = $this->store->find($organizationId, $id);
        if ($p === null || ! $p->isSupplier) {
            return null;
        }
        $term = $p->paymentTermId === null ? null : $this->store->findPaymentTerm($organizationId, $p->paymentTermId);

        return new SupplierSummary(
            $p->id,
            $p->reference,
            $p->name,
            $p->taxId,
            $p->email,
            $p->phone,
            $p->status,
            $p->paymentTermId,
            $term?->days,
            $p->billingAddress,
            $p->shippingAddress,
        );
    }

    public function exists(string $organizationId, string $id): bool
    {
        return $this->findById($organizationId, $id) !== null;
    }

    public function requireActive(string $organizationId, string $id): SupplierSummary
    {
        $supplier = $this->findById($organizationId, $id) ?? throw new PartnerNotFound($id);
        if ($supplier->status === PartnerStatus::Archived) {
            throw new PartnerArchived($id);
        }

        return $supplier;
    }
}
