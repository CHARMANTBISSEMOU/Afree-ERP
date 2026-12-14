<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('base_module_installations', function (Blueprint $t): void {
            $t->foreignUuid('organization_id')->constrained('base_organizations')->cascadeOnDelete();
            $t->string('module_id', 80);
            $t->string('state', 16);
            $t->text('manifest')->nullable();
            $t->timestamps();
            $t->primary(['organization_id','module_id']);
        });
        Schema::create('base_module_previews', function (Blueprint $t): void {
            $t->foreignUuid('organization_id')->constrained('base_organizations')->cascadeOnDelete();
            $t->string('module_id', 80);
            $t->string('example');
            $t->timestamps();
            $t->primary(['organization_id','module_id']);
        });
        $id = DB::table('base_permissions')->where('code','afree.modules.manage')->value('id')
            ?? DB::table('base_permissions')->insertGetId(['code'=>'afree.modules.manage']);
        if ($role = DB::table('base_roles')->where('code','admin')->value('id')) {
            DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('base_module_previews');
        Schema::dropIfExists('base_module_installations');
        DB::table('base_permissions')->where('code','afree.modules.manage')->delete();
    }
};
