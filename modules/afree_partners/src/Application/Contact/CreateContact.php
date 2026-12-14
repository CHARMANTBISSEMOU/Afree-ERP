<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Contact;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute un contact à une fiche partenaire active dans une transaction (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - Cas d'usage (Service applicatif) : une classe = une action métier, transaction ouverte ici et jamais en contrôleur.
 * - Intégrité transactionnelle : si le nouveau contact est principal, l'ancien principal est retiré dans la même transaction.
 */
final class CreateContact
{
    public function handle(Partner $partner, ContactInput $input, Actor $actor): Contact
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        return DB::transaction(function () use ($partner, $input, $actor): Contact {
            if ($input->isPrimary) {
                Contact::query()
                    ->forOrganization($actor->organizationId)
                    ->forPartner($partner->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false, 'updated_by' => $actor->userId]);
            }

            $contact = new Contact;
            $contact->organization_id = $actor->organizationId;
            $contact->partner_id = $partner->id;
            $contact->full_name = $input->fullName;
            $contact->job_title = $input->jobTitle;
            $contact->email = $input->email;
            $contact->phone = $input->phone;
            $contact->is_primary = $input->isPrimary;
            $contact->created_by = $actor->userId;
            $contact->updated_by = $actor->userId;
            $contact->save();

            return $contact;
        });
    }
}
