<?php

declare(strict_types=1);

namespace Afree\Partners\Listeners;

use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Support\Facades\DB;

/**
 * Listener idempotent réagissant à la désactivation d'un utilisateur (UserDeactivated)
 * afin de retirer ses affectations comme responsable commercial dans l'organisation concernée (tâche B5).
 *
 * Concepts POO / PHP utilisés :
 * - Idempotence : rejouer deux fois l'événement produit exactement le même état final sans erreur.
 * - Tolérance de format : accepte un objet événement ou un tableau associatif (camelCase ou snake_case)
 *   émis par le socle ou par le module Organisation.
 */
final class UnassignDeactivatedSalesRep
{
    /** @var list<string> Événements écoutés dès qu'ils sont émis par le socle ou Organisation. */
    public const EVENTS = [
        'Afree\\Organisation\\Contracts\\Events\\UserDeactivated',
        'Afree\\Org\\Contracts\\Events\\UserDeactivated',
        'Afree\\Base\\Contracts\\Events\\UserDeactivated',
        'org.user.deactivated',
        'base.user.deactivated',
    ];

    /** @param object|array<string, mixed> $event */
    public function handle(object|array $event): int
    {
        if (is_array($event)) {
            $organizationId = $event['organizationId'] ?? $event['organization_id'] ?? null;
            $rawUserId = $event['userId'] ?? $event['user_id'] ?? null;
        } else {
            $organizationId = $event->organizationId ?? $event->organization_id ?? null;
            $rawUserId = $event->userId ?? $event->user_id ?? null;
        }

        $userId = is_int($rawUserId)
            ? $rawUserId
            : (is_string($rawUserId) && ctype_digit($rawUserId) ? (int) $rawUserId : null);

        if (! is_string($organizationId) || $organizationId === '' || $userId === null) {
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
