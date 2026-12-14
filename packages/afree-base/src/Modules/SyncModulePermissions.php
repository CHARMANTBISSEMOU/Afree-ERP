<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Enregistre les permissions déclarées dans les manifestes et les attribue au rôle admin. */
final class SyncModulePermissions extends Command
{
    protected $signature = 'afree:modules:permissions';

    protected $description = 'Enregistrer les permissions déclarées par les modules.';

    public function handle(ManifestRegistry $registry): int
    {
        $count = self::sync($registry, base_path('modules'));
        $this->info($count.' permissions de modules enregistrées.');

        return self::SUCCESS;
    }

    public static function sync(ManifestRegistry $registry, string $root): int
    {
        // Rien à faire tant que les tables du socle n'existent pas.
        if (! Schema::hasTable('base_role_permissions')) {
            return 0;
        }

        $codes = [];
        foreach ($registry->discover($root) as $manifest) {
            foreach ($manifest['permissions'] ?? [] as $permission) {
                // Deux formats acceptés : "code" ou {"code": "...", "label": "..."}.
                $code = is_string($permission) ? $permission : ($permission['code'] ?? null);
                if (is_string($code) && $code !== '') {
                    $codes[$code] = true;
                }
            }
        }

        DB::transaction(function () use ($codes): void {
            DB::table('base_roles')->insertOrIgnore(['code' => 'admin']);
            $admin = DB::table('base_roles')->where('code', 'admin')->value('id');

            foreach (array_keys($codes) as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id' => $admin,
                    'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
                ]);
            }
        });

        return count($codes);
    }
}
