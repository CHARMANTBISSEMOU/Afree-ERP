<?php

declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Sales\Domain\Quote\CustomerSnapshot;

/**
 * Valide le client d'un nouveau devis et en prend une copie.
 * Passe uniquement par Afree\Partners\Contracts : aucune lecture des tables partners_.
 */
final class CustomerSnapshotter
{
    public function __construct(private readonly CustomerQuery $customers) {}

    /**
     * @throws PartnerNotFound client introuvable, ou d'une autre organisation
     * @throws PartnerArchived client archivé : pas de nouveau devis
     */
    public function snapshot(string $organizationId, string $customerId): CustomerSnapshot
    {
        $customer = $this->customers->requireActive($organizationId, $customerId);

        return new CustomerSnapshot(
            $customer->id,
            $customer->reference,
            $customer->name,
            $customer->taxId,
            $customer->billingAddress === null ? null : $this->address($customer->billingAddress),
            $customer->paymentTermDays,
        );
    }

    /** @return array<string, string|null> */
    private function address(AddressSummary $a): array
    {
        return [
            'line1' => $a->line1,
            'line2' => $a->line2,
            'city' => $a->city,
            'region' => $a->region,
            'postal_code' => $a->postalCode,
            'country' => $a->country,
        ];
    }
}
