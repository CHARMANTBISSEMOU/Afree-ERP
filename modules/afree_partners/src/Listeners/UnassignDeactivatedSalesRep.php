<?php

declare(strict_types=1);

namespace Afree\Partners\Listeners;

use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Support\Facades\DB;

/**
 * Listener idempotent réagissant à la désactivation d'un utilisateur (UserDeactivated)
 * afin de détacher le responsable commercial des partenaires concernés (tâche B5, issue #91).
 *
 * Concepts POO / PHP utilisés :
 * - Idempotence : rejouer deux fois l'événement produit exactement le même état final sans erreur.
 * - Découplage : accepte tout objet événement portant organizationId et userId sans dépendre d'une classe interne d'Organisation.
 */
final class UnassignDeactivatedSalesRep
{
    public function handle(object $event): int
    {
        $organizationId = $event->organizationId ?? null;
        $userId = $event->userId ?? null;

        if (! is_string($organizationId) || $organizationId === '' || ! is_int($userId)) {
            return 0;
        }

        return $this->unassign($organizationId, $userId);
    }

    public function unassign(string $organizationId, int $userId): int
    {
        return DB::transaction(static fn (): int => Partner::query()
            ->forOrganization($organizationId)
            ->where('sales_rep_user_id', $userId)
            ->update(['sales_rep_user_id' => null]));
    }
}
