<?php

declare(strict_types=1);

namespace Afree\Purchase\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre les permissions déclarées du module Achats dans base_permissions.
 */
final class SyncPurchasePermissions extends Command
{
    protected $signature = 'purchase:permissions {--role= : Code du rôle auquel attribuer les permissions} {--grant=* : Permissions Achats à attribuer}';

    protected $description = 'Enregistre les permissions du module Achats sans attribution implicite.';

    public function handle(): int
    {
        $manifest = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2).'/module.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        /** @var list<string> $codes */
        $codes = $manifest['permissions'];
        /** @var list<string> $grants */
        $grants = $this->option('grant');
        $role = $this->option('role');

        if (array_diff($grants, $codes) !== [] || ($role === null) !== ($grants === [])) {
            $this->error('Indiquez un rôle et les permissions Achats à attribuer, ou exécutez sans options pour les enregistrer.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($codes, $grants, $role): int {
            $roleId = $role === null ? null : DB::table('base_roles')->where('code', $role)->value('id');
            if ($role !== null && $roleId === null) {
                $this->error('Rôle introuvable : '.$role);

                return self::FAILURE;
            }

            DB::table('base_permissions')->insertOrIgnore(
                array_map(static fn (string $code): array => ['code' => $code], $codes)
            );

            foreach ($grants as $code) {
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
                ]);
            }

            $this->info('Permissions Achats enregistrées.');

            return self::SUCCESS;
        }, 3);
    }
}
