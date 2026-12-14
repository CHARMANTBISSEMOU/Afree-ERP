<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\PaymentTermSummary;

/**
 * Contrat de lecture des conditions de paiement par organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Interface : expose les opérations attendues sans lier les consommateurs à une base précise.
 * - Abstraction : une implémentation réelle ou un faux de test peut satisfaire le même contrat.
 */
interface PaymentTermQuery
{
    public function findById(string $organizationId, string $id): ?PaymentTermSummary;

    /** @return list<PaymentTermSummary> */
    public function listActive(string $organizationId): array;
}
