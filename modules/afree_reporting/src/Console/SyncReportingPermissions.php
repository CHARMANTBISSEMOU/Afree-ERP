<?php

declare(strict_types=1);

namespace Afree\Reporting\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repli local : crée les permissions reporting.* et les attribue à un rôle (admin par défaut).
 * À relancer sur une base neuve après la création du premier administrateur.
 */
final class SyncReportingPermissions extends Command
{
    public const CODES = ['reporting.dashboard.read', 'reporting.alert.read', 'reporting.rule.manage', 'reporting.report.run', 'reporting.export.run'];

    protected $signature = 'reporting:permissions {--role=admin : Code du rôle qui reçoit toutes les permissions}';

    protected $description = 'Créer les permissions du module Pilotage et les attribuer à un rôle.';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        $roleId = DB::table('base_roles')->where('code', $role)->value('id');
        if ($roleId === null) {
            $this->error('Rôle introuvable : '.$role.'.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($roleId): void {
            foreach (self::CODES as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        });

        $this->info(count(self::CODES).' permissions attribuées au rôle '.$role.'.');

        return self::SUCCESS;
    }
}
