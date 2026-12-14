<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;

/**
 * Création d'un client par un autre module (CRM).
 *
 * @transactional s'exécute dans la transaction de l'appelant.
 *
 * Concepts POO / PHP utilisés :
 * - Interface : décrit une opération publique sans imposer sa classe d'implémentation.
 * - Abstraction : le CRM dépend de ce contrat, pas de `CreateCustomer` ni des tables du module.
 * - Type-hint : l'objet `NewCustomerData` fixe les données d'entrée et `CustomerSummary` la réponse.
 */
interface CustomerCommand
{
    /**
     * Rejouer une demande (même organisation, même requestId) renvoie la fiche déjà obtenue, sans rien créer.
     * Les autres données du rejeu sont ignorées. Une demande refusée n'est pas mémorisée.
     *
     * Si le NIU appartient à un fournisseur actif, le rôle client est ajouté à sa fiche.
     *
     * @throws DuplicatePartner NIU déjà porté par un client
     * @throws PartnerArchived NIU porté par une fiche archivée, ou fiche de la demande archivée depuis
     */
    public function create(string $organizationId, NewCustomerData $data): CustomerSummary;
}
