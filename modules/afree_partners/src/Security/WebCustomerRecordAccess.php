<?php

declare(strict_types=1);

namespace Afree\Partners\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\CustomerRecordAccess;
use Afree\Partners\PartnersServiceProvider;
use Illuminate\Support\Facades\Schema;

final class WebCustomerRecordAccess implements CustomerRecordAccess
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly PartnersGate $gate,
        private readonly CustomerQuery $customers,
    ) {}

    public function canOpen(int $userId, string $organizationId, string $customerId): bool
    {
        $module = PartnersServiceProvider::MODULE_ID;

        return ($this->modules->entries($organizationId)[$module]['state'] ?? null) === 'active'
            && $this->modules->permitted($userId, $organizationId, ModuleLifecycle::permission($module))
            && $this->gate->allows($userId, $organizationId, PartnersGate::code('customer', 'read'))
            && Schema::hasTable('partners_partners')
            && $this->customers->exists($organizationId, $customerId);
    }
}
