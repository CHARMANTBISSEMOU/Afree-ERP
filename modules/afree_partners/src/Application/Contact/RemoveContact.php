<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Contact;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Retire un contact par suppression logique (deleted_at) dans une transaction (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - Suppression logique (SoftDeletes) : préserve la traçabilité sans perdre l'historique.
 * - Désactive is_primary avant suppression pour garder un état cohérent.
 */
final class RemoveContact
{
    public function handle(Partner $partner, Contact $contact, Actor $actor): void
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        DB::transaction(function () use ($contact, $actor): void {
            $contact->is_primary = false;
            $contact->updated_by = $actor->userId;
            $contact->save();
            $contact->delete();
        });
    }
}
