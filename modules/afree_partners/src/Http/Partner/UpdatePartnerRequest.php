<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

/**
 * Remplacement complet de la fiche (PUT). Le droit « update » dépend de la fiche chargée :
 * il est vérifié dans le contrôleur, après la recherche dans l'organisation courante (404 avant 403).
 *
 * Concepts POO / PHP utilisés :
 * - Classe fille minimale : elle hérite des règles et ne redéfinit que authorize().
 */
final class UpdatePartnerRequest extends PartnerRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
