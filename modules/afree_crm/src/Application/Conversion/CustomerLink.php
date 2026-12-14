<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

use Illuminate\Support\Facades\Route;

/**
 * Lien vers la fiche client tenue par Partenaires. Le CRM ne copie pas la fiche :
 * il garde l'identifiant et renvoie l'utilisateur vers l'écran public du module Partenaires.
 */
final class CustomerLink
{
    public const ROUTE = 'partners.show';

    public static function to(string $customerId): string
    {
        return Route::has(self::ROUTE)
            ? route(self::ROUTE, $customerId)
            : url('espace/afree_partners/fiche/'.$customerId);
    }
}
