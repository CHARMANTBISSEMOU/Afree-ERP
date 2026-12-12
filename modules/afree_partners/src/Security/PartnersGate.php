<?php

declare(strict_types=1);

namespace Afree\Partners\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Partners\PartnersServiceProvider;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle fin des droits du module (cahier des charges §5.2).
 *
 * Repli (ADR 0002, décision D3) : tant qu'un code partners.* n'existe pas dans base_permissions,
 * la permission du module (afree.modules.afree_partners.read) suffit. Dès que le code
 * existe, seule son attribution réelle à un rôle compte.
 *
 * Concepts POO / PHP utilisés :
 * - Encapsulation : la règle « vrai code ou repli » est cachée derrière allows() ; les appelants ne connaissent pas les détails.
 * - Injection de dépendances par le constructeur : OrganizationContext est fourni par le conteneur de Laravel, pas créé avec new.
 * - Promotion de propriété (PHP 8) : « private readonly OrganizationContext $context » dans le constructeur déclare et remplit la propriété.
 * - readonly (PHP 8.1) : la propriété ne peut être écrite qu'une fois, dans le constructeur.
 * - Méthode statique (code()) : appelée sur la classe, sans objet ; utile pour une fonction pure sans état.
 * - Opérateur ??= : n'évalue et n'affecte la valeur que si la clé est absente (mémoïsation simple, un seul accès base par code).
 */
final class PartnersGate
{
    public const ACTIONS = ['read', 'create', 'update', 'archive'];

    public const ROLES = ['customer', 'supplier'];

    /** @var list<string> Codes que le module déclare (D3). */
    public const CODES = [
        'partners.customer.read', 'partners.customer.create', 'partners.customer.update', 'partners.customer.archive',
        'partners.supplier.read', 'partners.supplier.create', 'partners.supplier.update', 'partners.supplier.archive',
        'partners.import.run', 'partners.settings.manage',
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public static function code(string $role, string $action): string
    {
        return 'partners.'.$role.'.'.$action;
    }

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }
        if (! config('partners.permissions_fallback', true) || $this->codeExists($code)) {
            return false;
        }

        return $this->context->permits($userId, $organizationId, ModuleLifecycle::permission(PartnersServiceProvider::MODULE_ID));
    }

    /**
     * Lecture : il suffit d'un des rôles du partenaire.
     *
     * @param  list<string>  $roles
     */
    public function allowsAny(int $userId, string $organizationId, string $action, array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->allows($userId, $organizationId, self::code($role, $action))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Écriture : il faut le droit pour chacun des rôles concernés.
     *
     * @param  list<string>  $roles
     */
    public function allowsAll(int $userId, string $organizationId, string $action, array $roles): bool
    {
        if ($roles === []) {
            return false;
        }
        foreach ($roles as $role) {
            if (! $this->allows($userId, $organizationId, self::code($role, $action))) {
                return false;
            }
        }

        return true;
    }

    private function codeExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}
