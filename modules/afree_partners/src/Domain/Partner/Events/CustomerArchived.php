<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

/**
 * Concepts POO / PHP utilisés :
 * - Classe finale qui hérite de CustomerEvent et implémente la méthode abstraite name() (polymorphisme : chaque événement donne son propre nom).
 * - Les concepts communs (classe abstraite, interface, méthode modèle) sont décrits dans PartnerEvent.
 */
final class CustomerArchived extends CustomerEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        string $customerId,
        string $reference,
        string $name,
        public readonly string $archivedAt,
    ) {
        parent::__construct($organizationId, $correlationId, $customerId, $reference, $name);
    }

    public function name(): string
    {
        return 'partners.customer.archived';
    }

    protected function extra(): array
    {
        return ['archivedAt' => $this->archivedAt];
    }
}
