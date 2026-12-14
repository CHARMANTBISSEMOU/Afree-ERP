<?php

declare(strict_types=1);

namespace Afree\Inventory\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncInventoryPermissions extends Command
{
    protected $signature = 'inventory:permissions {--role= : Code du rôle auquel attribuer les droits} {--grant=* : Droits complets à attribuer}';
    protected $description = 'Enregistre les droits du module Stocks et applique uniquement les attributions demandées';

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
            $this->error('Indiquez un rôle et les droits Stocks à attribuer, ou lancez sans options pour les enregistrer.');
            return self::FAILURE;
        }

        return DB::transaction(function () use ($codes, $grants, $role): int {
            $roleId = $role === null ? null : DB::table('base_roles')->where('code', $role)->value('id');
            if ($role !== null && $roleId === null) {
                $this->error('Rôle introuvable.');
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

            $this->info('Droits Stocks enregistrés.');
            return self::SUCCESS;
        }, 3);
    }
}
