<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Address;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute une ou plusieurs adresses à une fiche partenaire active (tâche B3).
 *
 * Concepts POO / PHP utilisés :
 * - Transaction atomique : garantit qu'une seule adresse par type reste marquée par défaut.
 * - Réutilisabilité : createMany() peut s'exécuter dans la transaction appelante de création de fiche via API.
 */
final class CreateAddress
{
    public function handle(Partner $partner, AddressInput $input, Actor $actor): Address
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        return DB::transaction(fn (): Address => $this->persist($partner, $input, $actor));
    }

    /**
     * Crée un lot d'adresses dans une transaction unique (ou celle de l'appelant).
     *
     * @param  list<AddressInput>  $inputs
     * @return list<Address>
     */
    public function createMany(Partner $partner, array $inputs, Actor $actor): array
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        return DB::transaction(function () use ($partner, $inputs, $actor): array {
            $created = [];
            foreach ($inputs as $input) {
                $created[] = $this->persist($partner, $input, $actor);
            }

            return $created;
        });
    }

    private function persist(Partner $partner, AddressInput $input, Actor $actor): Address
    {
        if ($input->isDefault) {
            Address::query()
                ->forOrganization($actor->organizationId)
                ->forPartner($partner->id)
                ->ofType($input->type)
                ->where('is_default', true)
                ->update(['is_default' => false, 'updated_by' => $actor->userId]);
        }

        $address = new Address;
        $address->organization_id = $actor->organizationId;
        $address->partner_id = $partner->id;
        $address->type = $input->type;
        $address->line1 = $input->line1;
        $address->line2 = $input->line2;
        $address->city = $input->city;
        $address->region = $input->region;
        $address->postal_code = $input->postalCode;
        $address->country = $input->country;
        $address->is_default = $input->isDefault;
        $address->created_by = $actor->userId;
        $address->updated_by = $actor->userId;
        $address->save();

        return $address;
    }
}
