<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

/**
 * Résumé immuable d'une commande fournisseur.
 */
final readonly class PurchaseOrderSummary
{
    /**
     * @param  list<PurchaseOrderLineSummary>  $lines
     */
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $reference,
        public string $supplierId,
        public string $supplierName,
        public string $status,
        public string $currency,
        public string $totalExclTax,
        public string $totalTax,
        public string $totalInclTax,
        public array $lines = [],
    ) {}
}
