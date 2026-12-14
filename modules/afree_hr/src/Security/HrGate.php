<?php

declare(strict_types=1);
namespace Afree\Hr\Security;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\DB;
final class HrGate {
 public function __construct(private readonly OrganizationContext $organizations) {}
 public function allows(int $userId,string $organizationId,string $permission): bool { if($this->organizations->permits($userId,$organizationId,$permission)) return true; if(!config('hr.permissions_fallback',false) || DB::table('base_permissions')->where('code',$permission)->exists()) return false; return $this->organizations->permits($userId,$organizationId,'afree.modules.afree_hr.read'); }
}
