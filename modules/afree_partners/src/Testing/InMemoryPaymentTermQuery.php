<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\PaymentTermSummary;
use Afree\Partners\Contracts\Services\PaymentTermQuery;

/**
 * Fausse lecture des conditions de paiement, pour les tests.
 *
 * Concepts POO / PHP utilisés :
 * - Délégation : la classe transmet chaque appel au magasin en mémoire.
 */
final class InMemoryPaymentTermQuery implements PaymentTermQuery
{
    public function __construct(private readonly InMemoryPartnerStore $store) {}

    public function findById(string $organizationId, string $id): ?PaymentTermSummary
    {
        return $this->store->findPaymentTerm($organizationId, $id);
    }

    public function listActive(string $organizationId): array
    {
        return $this->store->activePaymentTerms($organizationId);
    }
}
