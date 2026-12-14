<?php

declare(strict_types=1);

namespace Afree\Purchase\Security;

use Afree\Base\Tenancy\OrganizationContext;

/**
 * Contrôle fin des permissions déclarées du module Achats, sans aucune vérification de rôle codée en dur.
 */
final class PurchaseGate
{
    /** @var list<string> */
    public const CODES = [
        'purchase.order.read',
        'purchase.order.create',
        'purchase.order.submit',
        'purchase.order.approve',
        'purchase.order.cancel',
        'purchase.receipt.create',
        'purchase.approval.manage',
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
