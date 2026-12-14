<?php

declare(strict_types=1);

namespace Afree\Hr\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\HrServiceProvider;
use Illuminate\Support\Facades\DB;

/**
 * Droits des pointages. Repli (comme afree_partners) : tant qu'un code hr.attendance.*
 * n'existe pas dans base_permissions, la permission du module suffit. Dès que le code
 * existe, seule son attribution réelle à un rôle compte.
 */
final class AttendanceGate
{
    public const READ = 'hr.attendance.read';

    public const WRITE = 'hr.attendance.write';

    public const CORRECT = 'hr.attendance.correct';

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }
        if (! config('hr.permissions_fallback', true) || $this->codeExists($code)) {
            return false;
        }

        return $this->context->permits($userId, $organizationId, ModuleLifecycle::permission(HrServiceProvider::MODULE_ID));
    }

    /** Droit réellement attribué, sans repli sur la permission du module (opérations administratives). */
    public function grants(int $userId, string $organizationId, string $code): bool
    {
        return $this->context->permits($userId, $organizationId, $code);
    }

    private function codeExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}
