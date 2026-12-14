<?php

declare(strict_types=1);

namespace Afree\Inventory\Security;

use Afree\Base\Tenancy\OrganizationContext;

final class InventoryGate
{
    /** @var list<string> */
    public const CODES = [
        'inventory.stock.read',
        'inventory.movement.create',
        'inventory.reservation.manage',
        'inventory.adjustment.create',
        'inventory.adjustment.validate',
        'inventory.warehouse.manage',
    ];

    public function __construct(private readonly OrganizationContext $organizations) {}

    public function allows(int $userId, string $organizationId, string $permission): bool
    {
        return $this->organizations->permits($userId, $organizationId, $permission);
    }

    public function allowsAny(int $userId, string $organizationId, string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->allows($userId, $organizationId, $permission)) {
                return true;
            }
        }

        return false;
    }
}
