<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Contracts\Dto\OrganizationUser;
use Afree\Base\Contracts\Services\UserDirectory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class EloquentUserDirectory implements UserDirectory
{
    public function isAvailable(string $organizationId = ''): bool
    {
        if (! Schema::hasTable('base_memberships') || ! Schema::hasTable('base_users')) {
            return false;
        }

        if ($organizationId !== '' && Schema::hasTable('base_organizations')) {
            return DB::table('base_organizations')
                ->where('id', $organizationId)
                ->where('active', true)
                ->exists();
        }

        return true;
    }

    public function listActiveUsers(string $organizationId): array
    {
        if (! $this->isAvailable($organizationId)) {
            return [];
        }

        $rows = $this->activeQuery($organizationId)
            ->orderBy('u.name')
            ->orderBy('u.id')
            ->get(['u.id', 'u.name', 'u.email', 'u.username']);

        $options = [];
        foreach ($rows as $row) {
            $contact = is_string($row->email) && $row->email !== ''
                ? $row->email
                : (is_string($row->username ?? null) && $row->username !== '' ? $row->username : null);
            $options[] = new OrganizationUser((int) $row->id, (string) $row->name, $contact);
        }

        return $options;
    }

    public function findActiveUser(string $organizationId, int $userId): ?OrganizationUser
    {
        if (! $this->isAvailable($organizationId)) {
            return null;
        }

        $row = $this->activeQuery($organizationId)
            ->where('u.id', $userId)
            ->first(['u.id', 'u.name', 'u.email', 'u.username']);

        if ($row === null) {
            return null;
        }

        $contact = is_string($row->email) && $row->email !== ''
            ? $row->email
            : (is_string($row->username ?? null) && $row->username !== '' ? $row->username : null);

        return new OrganizationUser((int) $row->id, (string) $row->name, $contact);
    }

    public function existsInOrganization(string $organizationId, int $userId): bool
    {
        if (! $this->isAvailable($organizationId)) {
            return false;
        }

        return $this->activeQuery($organizationId)->where('u.id', $userId)->exists();
    }

    private function activeQuery(string $organizationId): Builder
    {
        return DB::table('base_memberships as m')
            ->join('base_organizations as o', 'o.id', '=', 'm.organization_id')
            ->join('base_users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $organizationId)
            ->where('m.active', true)
            ->where('o.active', true);
    }
}
