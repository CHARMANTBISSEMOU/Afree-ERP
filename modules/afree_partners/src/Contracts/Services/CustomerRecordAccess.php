<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

/** Autorisation du lien vers une fiche client dans l’interface Partenaires. */
interface CustomerRecordAccess
{
    public function canOpen(int $userId, string $organizationId, string $customerId): bool;
}
