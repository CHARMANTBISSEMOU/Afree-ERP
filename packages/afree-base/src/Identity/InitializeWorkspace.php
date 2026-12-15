<?php
declare(strict_types=1);
namespace Afree\Base\Identity;
use Afree\Base\Modules\ManifestRegistry;
use Afree\Base\Modules\SyncModulePermissions;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class InitializeWorkspace extends Command
{
    protected $signature = 'afree:initialiser {entreprise : Identifiant court interne} {email : Adresse de l’administrateur}';
    protected $description = 'Créer la première entreprise et son compte administrateur.';
    public function handle(): int
    {
        $key = trim((string)$this->argument('entreprise'));
        $email = strtolower(trim((string)$this->argument('email')));
        if (!preg_match('/^[a-z][a-z0-9-]{1,60}$/', $key) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>255) {
            $this->error('Identifiant ou adresse invalide.');
            return self::FAILURE;
        }
        if (User::whereEmail($email)->exists() || DB::table('base_organizations')->where('key',$key)->exists()) {
            $this->error('Cet identifiant ou ce compte existe déjà. Rien n’a été remplacé.');
            return self::FAILURE;
        }
        $password = $this->secret('Mot de passe (12 caractères minimum)');
        $confirm = $this->secret('Confirmez le mot de passe');
        if (!is_string($password) || strlen($password)<12 || strlen($password)>72 || $password!==$confirm) {
            $this->error('Mot de passe invalide ou confirmation différente.');
            return self::FAILURE;
        }
        DB::transaction(function () use ($key,$email,$password): void {
            $id = (string) Str::uuid();
            DB::table('base_organizations')->insert(['id'=>$id,'key'=>$key,'created_at'=>now(),'updated_at'=>now()]);
            $user = User::create(['name'=>'Administrateur','email'=>$email,'password'=>$password]);
            $membership = DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
            $role = DB::table('base_roles')->where('code','admin')->first();
            $roleId = $role?->id ?? DB::table('base_roles')->insertGetId(['code'=>'admin']);
            DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$roleId]);
            $permission = DB::table('base_permissions')->where('code','afree.home.read')->first();
            $permissionId = $permission?->id ?? DB::table('base_permissions')->insertGetId(['code'=>'afree.home.read']);
            DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$roleId,'permission_id'=>$permissionId]);
            $manageId = DB::table('base_permissions')->where('code','afree.modules.manage')->value('id');
            if ($manageId !== null) {
                DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$roleId,'permission_id'=>$manageId]);
            }
            SyncModulePermissions::sync(app(ManifestRegistry::class), base_path('modules'));
        });
        $this->info('Entreprise et compte administrateur créés.');
        return self::SUCCESS;
    }
}
