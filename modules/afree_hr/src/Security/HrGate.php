<?php

declare(strict_types=1);

namespace Afree\Hr\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\HrServiceProvider;
use Illuminate\Support\Facades\DB;

final class HrGate
{
    /** @var list<string> Permissions owned by the departments and teams block. */
    public const CODES = [
        'hr.department.read', 'hr.department.create', 'hr.department.update', 'hr.department.delete',
        'hr.team.read', 'hr.team.create', 'hr.team.update', 'hr.team.delete',
        'hr.team_member.read', 'hr.team_member.add', 'hr.team_member.remove',
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }

        if (! config('hr.permissions_fallback', false) || $this->codeExists($code)) {
            return false;
        }

        return $this->context->permits(
            $userId,
            $organizationId,
            ModuleLifecycle::permission(HrServiceProvider::MODULE_ID),
        );
    }

    private function codeExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}
