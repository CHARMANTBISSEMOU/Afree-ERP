<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner\Events;

/** Événement portant sur le rôle client d'une fiche partenaire.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage à deux niveaux : PartnerEvent -> CustomerEvent -> CustomerCreated ; chaque niveau ajoute ce qui lui est propre (ici customerId).
 * - parent::__construct(...) : appelle le constructeur de la classe parente pour remplir les champs communs.
 * - Méthode « crochet » (hook) extra() : vide par défaut, redéfinie seulement par les filles qui ont des champs en plus.
 */
abstract class CustomerEvent extends PartnerEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $customerId,
        string $reference,
        string $name,
    ) {
        parent::__construct($organizationId, $correlationId, $reference, $name);
    }

    public function partnerId(): string
    {
        return $this->customerId;
    }

    protected function payload(): array
    {
        return ['customerId' => $this->customerId, 'reference' => $this->reference, 'name' => $this->name] + $this->extra();
    }

    /** @return array<string, mixed> */
    protected function extra(): array
    {
        return [];
    }
}
