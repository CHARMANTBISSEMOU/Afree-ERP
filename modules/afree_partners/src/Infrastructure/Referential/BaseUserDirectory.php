<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Referential;

use Afree\Partners\Application\Referential\SalesRepOption;
use Afree\Partners\Application\Referential\UserDirectoryGateway;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repli connecté au moteur d'identité du socle (cahier §4.7, ADR 0002) tant que le module
 * Organisation n'expose pas encore le contrat public UserDirectory (tâche B5, issue #91).
 *
 * Ne retourne que les comptes membres actifs (base_memberships.active = true) d'une
 * organisation active (base_organizations.active = true).
 */
final class BaseUserDirectory implements UserDirectoryGateway
{
    public function isAvailable(string $organizationId = ''): bool
    {
        if (! (bool) config('partners.user_directory_fallback', true)) {
            return false;
        }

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
            $options[] = new SalesRepOption((int) $row->id, (string) $row->name, $contact);
        }

        return $options;
    }

    public function findActiveUser(string $organizationId, int $userId): ?SalesRepOption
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

        return new SalesRepOption((int) $row->id, (string) $row->name, $contact);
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
