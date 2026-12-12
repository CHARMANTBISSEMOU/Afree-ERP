<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

/** Événement portant sur le rôle fournisseur d'une fiche partenaire.
 *
 * Concepts POO / PHP utilisés :
 * - Même structure que CustomerEvent pour le rôle fournisseur (clé supplierId) ; voir les concepts décrits dans CustomerEvent.
 */
abstract class SupplierEvent extends PartnerEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $supplierId,
        string $reference,
        string $name,
    ) {
        parent::__construct($organizationId, $correlationId, $reference, $name);
    }

    public function partnerId(): string
    {
        return $this->supplierId;
    }

    protected function payload(): array
    {
        return ['supplierId' => $this->supplierId, 'reference' => $this->reference, 'name' => $this->name] + $this->extra();
    }

    /** @return array<string, mixed> */
    protected function extra(): array
    {
        return [];
    }
}
