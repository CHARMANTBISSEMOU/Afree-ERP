<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

use Afree\Partners\Contracts\Services\CustomerRecordAccess;
use Illuminate\Support\Facades\Route;

/**
 * Lien vers la fiche client tenue par Partenaires. Le CRM ne copie pas la fiche :
 * il garde l'identifiant et renvoie l'utilisateur vers l'écran public du module Partenaires.
 */
final class CustomerLink
{
    public const ROUTE = 'partners.show';

    public static function forViewer(int $userId, string $organizationId, string $customerId): ?string
    {
        return Route::has(self::ROUTE)
            && app()->bound(CustomerRecordAccess::class)
            && app(CustomerRecordAccess::class)->canOpen($userId, $organizationId, $customerId)
                ? route(self::ROUTE, $customerId)
                : null;
    }

    public static function to(string $customerId): string
    {
        return Route::has(self::ROUTE)
            ? route(self::ROUTE, $customerId)
            : url('espace/afree_partners/fiche/'.$customerId);
    }
}
