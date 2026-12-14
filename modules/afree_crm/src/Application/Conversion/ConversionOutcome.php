<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

enum ConversionOutcome: string
{
    /** Le prospect vient d'être rattaché à un client (créé ou existant). */
    case Converted = 'converted';
    /** Le prospect était déjà converti : on renvoie le client déjà associé, sans rien refaire. */
    case AlreadyConverted = 'already_converted';
    /** La fiche visée par Partenaires est archivée : la réactivation se décide dans Partenaires. */
    case Archived = 'archived';
    /** Le NIU appartient déjà à un client : le commercial peut rattacher cette fiche. */
    case DuplicateTaxId = 'duplicate_tax_id';
    /** Le client choisi n'existe pas dans l'organisation active. */
    case CustomerNotFound = 'customer_not_found';
    /** Données refusées par Partenaires (nom, e-mail, téléphone ou NIU). */
    case InvalidData = 'invalid_data';
    /** Le prospect n'est pas encore accepté (statut « qualifié ») : on ne le convertit pas. */
    case NotConvertible = 'not_convertible';
}
