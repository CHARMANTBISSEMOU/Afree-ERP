<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

/**
 * Concepts POO / PHP utilisés :
 * - Classe finale qui hérite de SupplierEvent et implémente la méthode abstraite name() (polymorphisme : chaque événement donne son propre nom).
 * - Les concepts communs (classe abstraite, interface, méthode modèle) sont décrits dans PartnerEvent.
 */
final class SupplierReactivated extends SupplierEvent
{
    public function name(): string
    {
        return 'partners.supplier.reactivated';
    }
}
