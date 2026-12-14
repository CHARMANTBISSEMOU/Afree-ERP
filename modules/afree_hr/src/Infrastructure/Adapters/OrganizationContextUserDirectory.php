<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Adapters;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Application\UserDirectory;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Adaptateur : cette classe traduit la question posée par afree_hr (UserDirectory) vers ce que sait
 *   faire le socle (OrganizationContext). Le reste du module ne connaît pas le socle.
 * - Injection de dépendances : le constructeur reçoit OrganizationContext, que Laravel fournit tout seul.
 *
 * Repli en attendant le socle : le socle ne publie pas encore de contrat pour les utilisateurs.
 * Le jour où il en publiera un, il suffira de remplacer cette classe.
 */
final class OrganizationContextUserDirectory implements UserDirectory
{
    public function __construct(private readonly OrganizationContext $organizations) {}

    public function isActiveMember(string $organizationId, int $userId): bool
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($organizationId)) {
            return false;
        }

        return $this->organizations->allows($userId, $organizationId);
    }
}