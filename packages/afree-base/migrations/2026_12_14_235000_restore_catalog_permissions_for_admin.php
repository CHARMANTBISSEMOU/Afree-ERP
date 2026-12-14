<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $admin = DB::table('base_roles')->where('code', 'admin')->value('id');
        if ($admin === null) {
            // Le premier démarrage attribue les droits si aucun administrateur n’existe encore.
            return;
        }

        $codes = [
            'catalog.product.read',
            'catalog.product.create',
            'catalog.product.update',
            'catalog.product.archive',
            'catalog.price.update',
            'catalog.taxrate.manage',
            'catalog.category.manage',
            'catalog.unit.manage',
            'catalog.cost.read',
        ];

        DB::transaction(function () use ($admin, $codes): void {
            DB::table('base_permissions')->insertOrIgnore(array_map(
                static fn (string $code): array => ['code' => $code],
                $codes,
            ));

            $grants = DB::table('base_permissions')->whereIn('code', $codes)->pluck('id')
                ->map(static fn ($id): array => ['role_id' => $admin, 'permission_id' => $id])
                ->all();

            DB::table('base_role_permissions')->insertOrIgnore($grants);
        });
    }

    public function down(): void
    {
        // Ne révoquer aucun droit partagé, qui peut avoir été attribué avant cette migration.
    }
};
