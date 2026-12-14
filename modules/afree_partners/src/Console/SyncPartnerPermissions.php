<?php

declare(strict_types=1);

namespace Afree\Partners\Console;

use Afree\Partners\Security\PartnersGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repli local (D3) : crée les codes partners.* et les attribue à un rôle.
 * Attention : dès qu'un code existe, le repli « permission du module » ne s'applique plus à ce code.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la commande hérite de Illuminate\Console\Command ; Laravel lit $signature pour connaître son nom et ses options.
 * - Propriétés protégées (protected) : visibles par la classe et ses classes filles, ici la classe parente Command qui les lit.
 * - Transaction : DB::transaction(fn) exécute tout ou rien ; une erreur annule toutes les insertions.
 */
final class SyncPartnerPermissions extends Command
{
    protected $signature = 'partners:permissions {--role=admin : Code du rôle qui reçoit toutes les permissions}';

    protected $description = 'Créer les permissions du module Partenaires et les attribuer à un rôle (repli local D3).';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        $roleId = DB::table('base_roles')->where('code', $role)->value('id');
        if ($roleId === null) {
            $this->error('Rôle introuvable : '.$role.'.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($roleId): void {
            foreach (PartnersGate::CODES as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        });
        $this->info(count(PartnersGate::CODES).' permissions attribuées au rôle '.$role.'.');

        return self::SUCCESS;
    }
}
