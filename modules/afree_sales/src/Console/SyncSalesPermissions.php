<?php

declare(strict_types=1);

namespace Afree\Sales\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncSalesPermissions extends Command
{
    protected $signature = 'sales:permissions {--role=admin : Rôle qui reçoit les permissions}';

    protected $description = 'Créer les permissions du module Ventes et les attribuer à un rôle.';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        $roleId = DB::table('base_roles')->where('code', $role)->value('id');
        if ($roleId === null) {
            $this->error('Rôle introuvable : '.$role.'.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($roleId): void {
            foreach (config('sales.permissions') as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $id = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        });
        $this->info('Permissions Ventes attribuées au rôle '.$role.'.');

        return self::SUCCESS;
    }
}
