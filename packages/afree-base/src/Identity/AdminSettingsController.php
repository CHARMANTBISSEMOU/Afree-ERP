<?php
declare(strict_types=1);
namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdminSettingsController
{
    private const PUBLIC_FIELDS=['smtp_host','smtp_port','smtp_tls','smtp_username','from_email'];

    private function organization(Request $r, OrganizationContext $ctx): string
    {
        $org=$r->attributes->get('organization_id');
        abort_unless($ctx->hasRole((int)$r->user()->id,$org,'admin'),403);
        return $org;
    }

    private function readConfig(string $org): array
    {
        $encrypted=DB::table('base_delivery_settings')->where('organization_id',$org)->value('encrypted_config');
        return $encrypted ? json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR):[];
    }

    public function channels(Request $r, OrganizationContext $ctx): Response
    {
        $org=$this->organization($r,$ctx);
        $config=$this->readConfig($org);
        $telegram=$config['telegram_account']??[];
        $pending=app(TelegramWebConnectionController::class)->pending($r,$org,(int)$r->user()->id);
        return response()->view('afree::identity.channels',[
            'fields'=>array_intersect_key($config,array_flip(self::PUBLIC_FIELDS)),
            'smtpSaved'=>isset($config['smtp_password']),
            'telegramApiId'=>$telegram['api_id']??'',
            'telegramApiHashSaved'=>isset($telegram['api_hash']),
            'telegramPublicUrl'=>$telegram['public_url']??'',
            'telegramLocalUrl'=>TelegramInvitationDelivery::localOrigin(),
            'telegramEnabled'=>$telegram['enabled']??false,
            'telegramReady'=>isset($telegram['account_id']),
            'telegramConnectionStep'=>$pending['step']??'phone',
            'telegramWebConnection'=>$r->isSecure() || TelegramInvitationDelivery::localOrigin()!==null,
        ],200,['Cache-Control'=>'private, no-store']);
    }

    public function saveChannels(Request $r, OrganizationContext $ctx): RedirectResponse
    {
        $org=$this->organization($r,$ctx);
        $data=$r->validate([
            'smtp_host'=>['nullable','string','max:253','regex:/^[A-Za-z0-9.-]+$/D'],
            'smtp_port'=>['nullable','integer','between:1,65535'],
            'smtp_tls'=>['required',Rule::in(['starttls','tls'])],
            'smtp_username'=>['nullable','string','max:255'],
            'from_email'=>['nullable','email','max:255'],
            'smtp_password'=>['nullable','string','max:1024'],
            'telegram_token'=>['nullable','string','max:160','regex:/^[0-9]+:[A-Za-z0-9_-]{20,}$/D'],
        ],['telegram_token.regex'=>'Le jeton Telegram doit être celui du bot.']);
        DB::transaction(function() use($org,$data): void {
            DB::table('base_organizations')->where('id',$org)->lockForUpdate()->first();
            $config=$this->readConfig($org);
            foreach (self::PUBLIC_FIELDS as $field) { $config[$field]=$data[$field]??null; }
            foreach (['smtp_password','telegram_token'] as $field) {
                if (isset($data[$field])) { $config[$field]=$data[$field]; }
            }
            DB::table('base_delivery_settings')->upsert([[
                'organization_id'=>$org,'encrypted_config'=>Crypt::encryptString(json_encode($config,JSON_THROW_ON_ERROR)),'updated_at'=>now(),
            ]],['organization_id'],['encrypted_config','updated_at']);
        });
        return redirect()->route('afree.admin.channels')->with('module_status','Configuration enregistrée. Aucun message envoyé.');
    }

    public function roles(Request $r, OrganizationContext $ctx): Response
    {
        $org=$this->organization($r,$ctx);
        $accounts=DB::table('base_memberships as m')->join('base_users as u','u.id','=','m.user_id')
            ->where('m.organization_id',$org)->where('m.active',true)->orderBy('u.name')->orderBy('u.id')
            ->paginate(20,['m.id as membership_id','u.id as user_id','u.name','u.username']);
        return response()->view('afree::identity.roles',compact('accounts','org','ctx'),200,['Cache-Control'=>'private, no-store']);
    }

    public function updateRole(Request $r,OrganizationContext $ctx,string $membership): RedirectResponse
    {
        $org=$this->organization($r,$ctx);
        $role=$r->validate(['role'=>['required',Rule::in(['member','admin'])]])['role'];
        DB::transaction(function () use ($r,$ctx,$org,$membership,$role): void {
            DB::table('base_organizations')->where('id',$org)->lockForUpdate()->first();
            abort_unless($ctx->hasRole((int)$r->user()->id,$org,'admin'),403);
            $row=DB::table('base_memberships')->where('id',$membership)->where('organization_id',$org)->where('active',true)->first();
            abort_unless($row,404);
            abort_if((int)$row->user_id===(int)$r->user()->id,403,'Vous ne pouvez pas changer votre propre rôle.');
            DB::table('base_roles')->insertOrIgnore(['code'=>$role]);
            $roles=DB::table('base_roles')->whereIn('code',['admin','member'])->pluck('id','code');
            $permission=DB::table('base_permissions')->where('code','afree.home.read')->value('id');
            if ($permission) { DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$roles[$role],'permission_id'=>$permission]); }
            DB::table('base_membership_roles')->where('membership_id',$row->id)->whereIn('role_id',$roles->values())->delete();
            DB::table('base_membership_roles')->insert(['membership_id'=>$row->id,'role_id'=>$roles[$role]]);
        });
        return redirect()->route('afree.admin.roles')->with('module_status','Rôle mis à jour dans cette organisation.');
    }
}