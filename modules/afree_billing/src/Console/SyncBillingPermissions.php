<?php

declare(strict_types=1);

namespace Afree\Billing\Console;

use Afree\Billing\Security\BillingGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncBillingPermissions extends Command
{
    protected $signature = 'billing:permissions {--role=admin : Code du rôle qui reçoit toutes les permissions}';

    protected $description = 'Créer les permissions du module Facturation et les attribuer à un rôle.';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        $roleId = DB::table('base_roles')->where('code', $role)->value('id');
        if ($roleId === null) {
            $this->error('Rôle introuvable : '.$role.'.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($roleId): void {
            foreach (BillingGate::CODES as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        });

        $this->info(count(BillingGate::CODES).' permissions Facturation attribuées au rôle '.$role.'.');

        return self::SUCCESS;
    }
}
