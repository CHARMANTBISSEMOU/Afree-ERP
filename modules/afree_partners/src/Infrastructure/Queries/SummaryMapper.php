<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Address\AddressType;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Referential\PaymentTerm;

/**
 * Transforme le modèle interne en objet du contrat : les autres modules ne voient jamais Eloquent.
 *
 * Concepts POO / PHP utilisés :
 * - DTO (objet de transfert) : copie immuable des données utiles.
 * - Méthodes statiques : aucune dépendance ni état à conserver.
 * - Arguments nommés : chaque valeur est reliée au bon champ du DTO.
 */
final class SummaryMapper
{
    public static function customer(Partner $p): CustomerSummary
    {
        return new CustomerSummary(...self::fields($p));
    }

    public static function supplier(Partner $p): SupplierSummary
    {
        return new SupplierSummary(...self::fields($p));
    }

    /** @return array<string, mixed> */
    private static function fields(Partner $p): array
    {
        $term = $p->payment_term_id === null
            ? null
            : PaymentTerm::query()->forOrganization($p->organization_id)->find($p->payment_term_id);

        return [
            'id' => $p->id,
            'reference' => $p->reference,
            'name' => $p->name,
            'taxId' => $p->tax_id,
            'email' => $p->email,
            'phone' => $p->phone,
            'status' => PartnerStatus::from($p->status->value),
            'paymentTermId' => $p->payment_term_id,
            'paymentTermDays' => $term?->days,
            'billingAddress' => self::address($p, AddressType::Billing),
            'shippingAddress' => self::address($p, AddressType::Shipping),
        ];
    }

    /** L'adresse par défaut du type demandé ; sinon la plus ancienne. */
    private static function address(Partner $p, AddressType $type): ?AddressSummary
    {
        return Address::query()
            ->forOrganization($p->organization_id)
            ->forPartner($p->id)
            ->ofType($type)
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->orderBy('id')
            ->first()
            ?->toSummary();
    }
}
