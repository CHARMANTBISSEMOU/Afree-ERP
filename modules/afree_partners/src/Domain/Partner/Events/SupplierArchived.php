<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

/**
 * Concepts POO / PHP utilisés :
 * - Classe finale qui hérite de SupplierEvent et implémente la méthode abstraite name() (polymorphisme : chaque événement donne son propre nom).
 * - Les concepts communs (classe abstraite, interface, méthode modèle) sont décrits dans PartnerEvent.
 */
final class SupplierArchived extends SupplierEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        string $supplierId,
        string $reference,
        string $name,
        public readonly string $archivedAt,
    ) {
        parent::__construct($organizationId, $correlationId, $supplierId, $reference, $name);
    }

    public function name(): string
    {
        return 'partners.supplier.archived';
    }

    protected function extra(): array
    {
        return ['archivedAt' => $this->archivedAt];
    }
}
