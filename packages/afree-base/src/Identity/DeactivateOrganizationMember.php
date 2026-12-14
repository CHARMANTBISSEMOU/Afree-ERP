<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Contracts\Events\UserDeactivated;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Opération du socle pour retirer l'accès à une organisation sans supprimer le compte. */
final readonly class DeactivateOrganizationMember
{
    public function __construct(private OrganizationContext $organizations) {}

    public function execute(string $organizationId, int $actorId, int $userId): bool
    {
        return DB::transaction(function () use ($organizationId, $actorId, $userId): bool {
            DB::table('base_organizations')->where('id', $organizationId)->lockForUpdate()->first();

            if ($actorId === $userId || ! $this->organizations->hasRole($actorId, $organizationId, 'admin')) {
                throw new AuthorizationException('Seul un administrateur peut désactiver un autre membre.');
            }

            $updated = DB::table('base_memberships')
                ->where('organization_id', $organizationId)
                ->where('user_id', $userId)
                ->where('active', true)
                ->update(['active' => false, 'updated_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            // Le retrait des affectations et la désactivation partagent la même transaction.
            event(new UserDeactivated($organizationId, $userId));

            return true;
        });
    }
}
