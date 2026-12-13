<?php

declare(strict_types=1);

namespace Afree\Billing\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\BillingServiceProvider;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle fin des droits du module Facturation (cahier des charges §6).
 *
 * Règles de sécurité :
 * - Lecture (`billing.payment.read`, `billing.invoice.read`) : si le code n'est pas encore déclaré
 *   dans base_permissions et que le repli local est actif, la permission d'accès module suffit.
 * - Écriture (`billing.payment.create`, etc.) : n'est JAMAIS accordée depuis un droit de lecture seul.
 *   En repli local avant exécution de `billing:permissions`, seul le rôle `admin` ayant accès au module
 *   peut écrire tant qu'aucun code `billing.*` n'est déclaré dans `base_permissions`.
 */
final class BillingGate
{
    /** @var list<string> */
    public const CODES = [
        'billing.invoice.read',
        'billing.invoice.create',
        'billing.invoice.issue',
        'billing.invoice.cancel',
        'billing.payment.read',
        'billing.payment.create',
        'billing.creditnote.create',
        'billing.settings.update',
    ];

    /** @var list<string> */
    private const READ_CODES = [
        'billing.invoice.read',
        'billing.payment.read',
    ];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }

        if ($this->codeExists($code)) {
            return false;
        }

        if (! (bool) config('billing.permissions_fallback', true)) {
            return false;
        }

        $modulePermission = ModuleLifecycle::permission(BillingServiceProvider::MODULE_ID);
        if (! $this->context->permits($userId, $organizationId, $modulePermission)) {
            return false;
        }

        if (in_array($code, self::READ_CODES, true)) {
            return true;
        }

        // Ne jamais déduire un droit d'écriture depuis la lecture seule :
        // repli réservé au rôle admin tant qu'aucune permission billing.* n'est encore déclarée.
        return ! $this->anyBillingCodeExists()
            && $this->context->hasRole($userId, $organizationId, 'admin');
    }

    private function codeExists(string $code): bool
    {
        return DB::table('base_permissions')->where('code', $code)->exists();
    }

    private function anyBillingCodeExists(): bool
    {
        return DB::table('base_permissions')->where('code', 'like', 'billing.%')->exists();
    }
}
