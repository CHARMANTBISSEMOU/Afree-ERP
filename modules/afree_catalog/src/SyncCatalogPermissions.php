<?php
declare(strict_types=1);
namespace Afree\Catalog;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncCatalogPermissions extends Command
{
    protected $signature = 'catalog:permissions {--role= : Code du rôle auquel attribuer les droits} {--grant=* : Droits complets à attribuer}';
    protected $description = 'Enregistre les droits du Catalogue et applique uniquement les attributions demandées';

    public function handle(): int
    {
        $manifest = json_decode(file_get_contents(__DIR__.'/../module.json'), true, flags: JSON_THROW_ON_ERROR);
        $codes = $manifest['permissions'];
        $grants = $this->option('grant');
        $role = $this->option('role');
        if (array_diff($grants, $codes) || ($role === null) !== ($grants === [])) {
            $this->error('Indiquez un rôle et les droits Catalogue à attribuer, ou lancez sans options pour les enregistrer.');
            return self::FAILURE;
        }
        return DB::transaction(function () use ($codes, $grants, $role): int {
            $roleId = $role === null ? null : DB::table('base_roles')->where('code', $role)->value('id');
            if ($role !== null && $roleId === null) {
                $this->error('Rôle introuvable.');
                return self::FAILURE;
            }
            DB::table('base_permissions')->insertOrIgnore(array_map(fn(string $code) => ['code'=>$code], $codes));
            foreach ($grants as $code) {
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id'=>$roleId,
                    'permission_id'=>DB::table('base_permissions')->where('code', $code)->value('id'),
                ]);
            }
            $this->info('Droits Catalogue enregistrés.');
            return self::SUCCESS;
        }, 3);
    }
}
