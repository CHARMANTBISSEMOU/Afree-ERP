<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Domain\Partner\Partner;

/**
 * Transforme le modèle interne en objet du contrat : les autres modules ne voient jamais Eloquent.
 * Adresses et condition de paiement restent null tant que leurs tables n'existent pas.
 *
 * Concepts POO / PHP utilisés :
 * - DTO (objet de transfert) : copie immuable des données utiles.
 * - Méthodes statiques : aucune dépendance ni état à conserver.
 */
final class SummaryMapper
{
    public static function customer(Partner $p): CustomerSummary
    {
        return new CustomerSummary($p->id, $p->reference, $p->name, $p->tax_id, $p->email, $p->phone, PartnerStatus::from($p->status->value));
    }

    public static function supplier(Partner $p): SupplierSummary
    {
        return new SupplierSummary($p->id, $p->reference, $p->name, $p->tax_id, $p->email, $p->phone, PartnerStatus::from($p->status->value));
    }
}
