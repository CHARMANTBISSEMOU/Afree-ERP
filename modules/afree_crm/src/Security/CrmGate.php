<?php

declare(strict_types=1);

namespace Afree\Crm\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Crm\CrmServiceProvider;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\DB;

final class CrmGate
{
    /** @var array<string, bool> */
    private array $known = [];

    public const EMAIL_SETTINGS_MANAGE = 'crm.email_settings.manage';

    /** @var list<string> */
    public const CODES = [
        'crm.lead.read', 'crm.lead.create', 'crm.lead.update', 'crm.lead.convert',
        'crm.opportunity.read', 'crm.opportunity.create', 'crm.opportunity.update',
        'crm.activity.manage', 'crm.target.manage',
        'crm.followup.read', 'crm.followup.schedule', 'crm.followup.cancel',
        self::EMAIL_SETTINGS_MANAGE,
    ];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }

        if ($code === self::EMAIL_SETTINGS_MANAGE || ! config('crm.permissions_fallback', true) || $this->permissionExists($code)) {
            return false;
        }

        return $this->context->permits(
            $userId,
            $organizationId,
            ModuleLifecycle::permission(CrmServiceProvider::MODULE_ID),
        );
    }

    private function permissionExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}
