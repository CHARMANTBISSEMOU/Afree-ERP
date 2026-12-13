<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Domain\Partner\PartnerKind;
use Afree\Partners\Domain\Partner\PartnerRules;

/**
 * Fausse création de client, pour les tests (CRM). Aucun événement n'est émis
 * et il n'y a pas de transaction : rien n'est annulé si l'appelant échoue ensuite.
 *
 * Concepts POO / PHP utilisés :
 * - Composition : la commande réutilise InMemoryCustomerQuery pour construire sa réponse.
 * - Enum PartnerKind::from() : refuse un type différent de 'company' ou 'individual'.
 */
final class InMemoryCustomerCommand implements CustomerCommand
{
    public function __construct(private readonly InMemoryPartnerStore $store) {}

    public function create(string $organizationId, NewCustomerData $data): CustomerSummary
    {
        $query = new InMemoryCustomerQuery($this->store);
        $replayed = $this->store->partnerIdForRequest($organizationId, $data->requestId);
        if ($replayed !== null) {
            return $query->requireActive($organizationId, $replayed);
        }

        PartnerKind::from($data->kind);
        $taxId = PartnerRules::normalizeTaxId($data->taxId);
        $existing = $this->store->findByTaxId($organizationId, $taxId);

        if ($existing === null) {
            $email = trim((string) $data->email);
            $phone = trim((string) $data->phone);
            $id = $this->store->addPartner(
                $organizationId,
                trim($data->name),
                taxId: $taxId,
                email: $email === '' ? null : mb_strtolower($email),
                phone: $phone === '' ? null : $phone,
            );
        } elseif ($existing->status === PartnerStatus::Archived) {
            throw new PartnerArchived($existing->id);
        } elseif ($existing->isCustomer) {
            throw new DuplicatePartner((string) $taxId, $existing->id);
        } else {
            // Fournisseur actif : on ajoute seulement le rôle client, la fiche reste la même.
            $existing->isCustomer = true;
            $id = $existing->id;
        }

        $this->store->rememberRequest($organizationId, $data->requestId, $id);

        return $query->requireActive($organizationId, $id);
    }
}
