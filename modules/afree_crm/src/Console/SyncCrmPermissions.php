<?php

declare(strict_types=1);

namespace Afree\Crm\Console;

use Afree\Crm\Security\CrmGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncCrmPermissions extends Command
{
    protected $signature = 'crm:permissions {--role=admin : Code du rôle qui reçoit les permissions CRM}';

    protected $description = 'Créer les permissions CRM et les attribuer à un rôle.';

    public function handle(): int
    {
        $roleId = DB::table('base_roles')->where('code', (string) $this->option('role'))->value('id');
        if ($roleId === null) {
            $this->error('Rôle introuvable : '.$this->option('role').'.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($roleId): void {
            foreach (CrmGate::CODES as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        });

        $this->info(count(CrmGate::CODES).' permissions attribuées au rôle '.$this->option('role').'.');

        return self::SUCCESS;
    }
}
