<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\Events\CustomerArchived;
use Afree\Partners\Domain\Partner\Events\CustomerCreated;
use Afree\Partners\Domain\Partner\Events\CustomerReactivated;
use Afree\Partners\Domain\Partner\Events\CustomerUpdated;
use Afree\Partners\Domain\Partner\Events\PartnerEvent;
use Afree\Partners\Domain\Partner\Events\SupplierArchived;
use Afree\Partners\Domain\Partner\Events\SupplierCreated;
use Afree\Partners\Domain\Partner\Events\SupplierReactivated;
use Afree\Partners\Domain\Partner\Events\SupplierUpdated;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Support\Facades\Log;

/**
 * Construit et émet les événements d'une fiche. Appelé dans la transaction du cas d'usage :
 * les événements partent seulement après le commit (ShouldDispatchAfterCommit).
 *
 * Concepts POO / PHP utilisés :
 * - Expression match (PHP 8) : comme un switch, mais renvoie une valeur, compare strictement (===) et lève une erreur si aucun cas ne correspond.
 * - Opérateur de décomposition (...) : ...$common étale un tableau en arguments ; [...$a, $b] fusionne des tableaux.
 * - Polymorphisme : make() renvoie le type abstrait PartnerEvent, quelle que soit la classe concrète créée.
 */
final class PartnerEvents
{
    /** @param list<string> $roles */
    public function emit(string $verb, array $roles, Partner $partner, Actor $actor): void
    {
        foreach ($roles as $role) {
            $event = $this->make($role, $verb, $partner, $actor);
            event($event);
            // Journal d'audit minimal en attendant l'AuditLogger du socle (D7) : aucune donnée personnelle.
            Log::info($event->name(), [
                'partner_id' => $partner->id,
                'organization_id' => $actor->organizationId,
                'user_id' => $actor->userId,
                'correlation_id' => $actor->correlationId,
            ]);
        }
    }

    private function make(string $role, string $verb, Partner $p, Actor $a): PartnerEvent
    {
        $common = [$a->organizationId, $a->correlationId, $p->id, $p->reference, $p->name];

        return match ([$role, $verb]) {
            ['customer', 'created'] => new CustomerCreated(...[...$common, $p->category_id]),
            ['customer', 'updated'] => new CustomerUpdated(...$common),
            ['customer', 'archived'] => new CustomerArchived(...[...$common, $this->archivedAt($p)]),
            ['customer', 'reactivated'] => new CustomerReactivated(...$common),
            ['supplier', 'created'] => new SupplierCreated(...[...$common, $p->category_id]),
            ['supplier', 'updated'] => new SupplierUpdated(...$common),
            ['supplier', 'archived'] => new SupplierArchived(...[...$common, $this->archivedAt($p)]),
            ['supplier', 'reactivated'] => new SupplierReactivated(...$common),
        };
    }

    private function archivedAt(Partner $partner): string
    {
        return ($partner->archived_at ?? now())->toIso8601ZuluString('microsecond');
    }
}
