<?php

declare(strict_types=1);

namespace Afree\Hr\Application;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Le service demande « cet utilisateur est-il membre ? »
 *   sans savoir comment la réponse est trouvée.
 *
 * Repli en attendant le socle : le socle ne publie pas encore de contrat pour interroger les utilisateurs.
 * Cette interface est volontairement très petite et reste dans afree_hr. Quand le socle fournira un
 * contrat officiel, il suffira de remplacer la classe qui l'implémente (dossier Infrastructure).
 */
interface UserDirectory
{
    /** Vrai si le compte est un membre actif de l'organisation. */
    public function isActiveMember(string $organizationId, int $userId): bool;
}