<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('org_profils', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->unique();
            $table->string('raison_sociale', 150);
            $table->string('numero_identification', 50)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('pays', 100)->nullable();
            $table->string('ville', 100)->nullable();
            $table->string('courriel')->nullable();
            $table->string('telephone', 35)->nullable();
            $table->string('devise', 3)->default('XAF');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->uuid('fichier_logo_id')->nullable();
            $table->string('logo_mime', 30)->nullable();
            $table->longText('logo_encode')->nullable();
            $table->timestamp('cree_le');
            $table->timestamp('modifie_le');
        });

        foreach (['org.profil.lire', 'org.profil.modifier'] as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $admin = DB::table('base_roles')->where('code', 'admin')->value('id');
            if ($admin !== null) {
                DB::table('base_role_permissions')->insertOrIgnore([
                    'role_id' => $admin,
                    'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissions = DB::table('base_permissions')->whereIn('code', ['org.profil.lire', 'org.profil.modifier']);
        DB::table('base_role_permissions')->whereIn('permission_id', (clone $permissions)->select('id'))->delete();
        $permissions->delete();
        Schema::dropIfExists('org_profils');
    }
};
