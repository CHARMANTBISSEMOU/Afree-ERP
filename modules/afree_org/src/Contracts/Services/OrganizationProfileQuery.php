<?php

declare(strict_types=1);

namespace Afree\Organisation\Contracts\Services;

use Afree\Organisation\Contracts\Dto\OrganizationLogo;
use Afree\Organisation\Contracts\Dto\OrganizationProfile;

/**
 * Contrat public de lecture du profil officiel d'une organisation.
 *
 * Tout autre module doit passer par cette interface plutôt que de lire
 * directement la table org_profils.
 */
interface OrganizationProfileQuery
{
    /**
     * Retourne le profil officiel de l'organisation, ou null s'il n'est pas encore initialisé.
     */
    public function findByOrganization(string $organizationId): ?OrganizationProfile;

    /**
     * Retourne le code devise ISO 4217 de l'organisation (ou $default si le profil n'existe pas encore).
     */
    public function currencyFor(string $organizationId, string $default = 'XAF'): string;

    /**
     * Retourne le logo officiel de l'organisation (octets, type MIME et dataUri()),
     * ou null si aucun logo valide n'est enregistré.
     */
    public function logoFor(string $organizationId): ?OrganizationLogo;
}
