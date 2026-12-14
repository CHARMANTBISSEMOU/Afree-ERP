<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Address;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Modifie une adresse existante d'un partenaire actif (tâche B3).
 */
final class UpdateAddress
{
    public function handle(Partner $partner, Address $address, AddressInput $input, Actor $actor): Address
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        return DB::transaction(function () use ($partner, $address, $input, $actor): Address {
            if ($input->isDefault) {
                Address::query()
                    ->forOrganization($actor->organizationId)
                    ->forPartner($partner->id)
                    ->ofType($input->type)
                    ->where('id', '!=', $address->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false, 'updated_by' => $actor->userId]);
            }

            $address->type = $input->type;
            $address->line1 = $input->line1;
            $address->line2 = $input->line2;
            $address->city = $input->city;
            $address->region = $input->region;
            $address->postal_code = $input->postalCode;
            $address->country = $input->country;
            $address->is_default = $input->isDefault;
            $address->updated_by = $actor->userId;
            $address->save();

            return $address;
        });
    }
}
