<?php
declare(strict_types=1);
namespace Afree\Base\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
final class OrganizationContext
{
    private function memberships(int $userId): Builder
    {
        return DB::table('base_memberships as m')
            ->join('base_organizations as o', 'o.id', '=', 'm.organization_id')
            ->where('m.user_id', $userId)->where('m.active', true)->where('o.active', true);
    }
    public function firstFor(int $userId): ?string
    {
        return $this->memberships($userId)->orderBy('m.id')->value('m.organization_id');
    }
    public function allows(int $userId, string $organizationId): bool
    {
        return $this->memberships($userId)->where('m.organization_id', $organizationId)->exists();
    }
    /** Names of the signed-in account's roles in the current organization. */
    public function roleLabels(int $userId,string $organizationId): array
    {
        $codes=$this->memberships($userId)->where('m.organization_id',$organizationId)
            ->join('base_membership_roles as mr','mr.membership_id','=','m.id')
            ->join('base_roles as r','r.id','=','mr.role_id')
            ->orderBy('r.code')->pluck('r.code')->all();
        return array_map(static fn($code)=>match($code){
            'admin'=>'Administrateur','member'=>'Membre','manager'=>'Responsable',
            default=>\Illuminate\Support\Str::headline($code),
        },$codes);
    }
    public function hasRole(int $userId, string $organizationId, string $code): bool
    {
        return $this->memberships($userId)->where('m.organization_id', $organizationId)
            ->join('base_membership_roles as mr','mr.membership_id','=','m.id')
            ->join('base_roles as r','r.id','=','mr.role_id')->where('r.code',$code)->exists();
    }

    public function permits(int $userId, string $organizationId, string $code): bool
    {
        return $this->memberships($userId)->where('m.organization_id', $organizationId)
            ->join('base_membership_roles as mr','mr.membership_id','=','m.id')
            ->join('base_role_permissions as rp','rp.role_id','=','mr.role_id')
            ->join('base_permissions as p','p.id','=','rp.permission_id')
            ->where('p.code',$code)->exists();
    }
}
