<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Contact;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Modifie un contact existant d'un partenaire actif (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - Transaction atomique : garantit l'unicité du contact principal lors d'un basculement.
 * - Encapsulation des règles métier dans la couche Application.
 */
final class UpdateContact
{
    public function handle(Partner $partner, Contact $contact, ContactInput $input, Actor $actor): Contact
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        return DB::transaction(function () use ($partner, $contact, $input, $actor): Contact {
            if ($input->isPrimary && ! $contact->is_primary) {
                Contact::query()
                    ->forOrganization($actor->organizationId)
                    ->forPartner($partner->id)
                    ->where('id', '!=', $contact->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false, 'updated_by' => $actor->userId]);
            }

            $contact->full_name = $input->fullName;
            $contact->job_title = $input->jobTitle;
            $contact->email = $input->email;
            $contact->phone = $input->phone;
            $contact->is_primary = $input->isPrimary;
            $contact->updated_by = $actor->userId;
            $contact->save();

            return $contact;
        });
    }
}
