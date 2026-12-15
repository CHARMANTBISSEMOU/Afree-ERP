<?php
declare(strict_types=1);
namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InvitationController
{
    private function office(Request $r, OrganizationContext $ctx): string
    {
        $org=$r->attributes->get('organization_id');
        abort_unless($ctx->hasRole((int)$r->user()->id,$org,'admin'),403);
        abort_unless(app()->environment('local','testing') || app(TelegramOrganizationSettings::class)->enabled($org),503);
        return $org;
    }

    public function index(Request $r, OrganizationContext $ctx): Response
    {
        $org=$this->office($r,$ctx);
        $uid=(int)$r->user()->id;
        $invitations=DB::table('base_invitations')->where('organization_id',$org)
            ->orderByDesc('id')->paginate(20);
        foreach ($invitations as $row) {
            $expiry=Carbon::parse($row->expires_at);
            $row->expires_at_display=$expiry->format('d/m/Y H:i').' '.$expiry->format('T');
            $row->status=match (true) {
                $row->used_at!==null => 'Acceptée',
                $expiry->isPast() => 'Expirée',
                $row->attempts>=5 => 'Bloquée',
                default => 'En attente',
            };
            $row->telegram_delivery = match ($row->telegram_delivery_status) {
                'sent' => 'Envoyé',
                'unreachable' => 'Non envoyé : numéro non joignable',
                'not_configured', 'not_connected', 'url_invalid', 'unavailable' => 'Non envoyé : configuration à vérifier',
                'rate_limited' => 'Non envoyé : limite Telegram atteinte',
                'unknown' => 'Non confirmé',
                'sending' => 'En cours ou non confirmé',
                default => 'Aucun envoi automatique',
            };
            $row->preview=null;
            if (app()->environment('local','testing') && $row->status==='En attente' && (int)$row->inviter_id===$uid && $row->encrypted_preview!==null) {
                try {
                    $preview=Crypt::decrypt($row->encrypted_preview, false);
                    $payload=json_decode($preview, true);
                    if (is_array($payload) && preg_match('/^[0-9]{6}$/D', $payload['code']??'')
                        && preg_match('/^[a-f0-9]{64}$/D', $payload['token']??'')) {
                        $row->preview=['url'=>route('afree.invitation.show',$payload['token']),'code'=>$payload['code']];
                    }
                } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                    // An older preview may be unreadable after rotation of the application key.
                }
            }
        }
        $telegramSettings=app(TelegramOrganizationSettings::class)->read($org);
        return response()->view('afree::identity.invite',['invitations'=>$invitations,'telegramEnabled'=>(bool) ($telegramSettings['enabled']??config('invitations.telegram.enabled')),
            'telegramConfigured'=>$telegramSettings!==null,
            'telegramAccountLinked'=>isset($telegramSettings['account_id'])],200,[
            'Cache-Control'=>'private, no-store',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }

    public function invite(Request $r, OrganizationContext $ctx, TelegramInvitationDelivery $telegram): RedirectResponse
    {
        $org=$this->office($r,$ctx);
        $channel=$r->validate(['channel'=>['required',Rule::in(['email','telegram'])]])['channel'];
        $local=app()->environment('local','testing');
        abort_unless($local || $channel==='telegram',422,'L’envoi par e-mail n’est pas configuré.');
        $sendTelegram=$channel==='telegram' && app(TelegramOrganizationSettings::class)->enabled($org);
        $recipient=$r->input('recipient');
        if (is_string($recipient)) {
            $recipient=$channel==='email' ? strtolower(trim($recipient)) : preg_replace('/[\s().-]+/u','',trim($recipient));
            $r->merge(['recipient'=>$recipient]);
        }
        $recipient=$r->validate(['recipient'=>['required','string','max:255',
            $channel==='email'?'email':'regex:/^\+[1-9][0-9]{6,14}$/D',
        ]],['recipient.regex'=>'Saisissez un numéro avec son indicatif international, en commençant par +.'])['recipient'];
        if ($channel==='email' && User::where('email',$recipient)->exists()) {
            throw ValidationException::withMessages(['recipient'=>'Cette adresse est déjà associée à un compte.']);
        }
        $token=bin2hex(random_bytes(32));
        $code=sprintf('%06d',random_int(0,999999));
        $id=DB::table('base_invitations')->insertGetId([
            'organization_id'=>$org,'inviter_id'=>$r->user()->id,'channel'=>$channel,'recipient'=>$recipient,
            'token_hash'=>hash('sha256',$token),'code_hash'=>Hash::make($code),'expires_at'=>now()->addHours(24),'created_at'=>now(),
            'encrypted_preview'=>$local ? Crypt::encryptString(json_encode(['token'=>$token,'code'=>$code],JSON_THROW_ON_ERROR)) : null,
            'telegram_delivery_status'=>$sendTelegram ? 'sending' : null,
        ]);
        $status='Invitation créée. Aucun message n’a été envoyé.';
        if ($sendTelegram) {
            $result=$telegram->send($org,$recipient,$token,$code);
            DB::table('base_invitations')->where('id',$id)->where('organization_id',$org)
                ->update(['telegram_delivery_status'=>$result]);
            $status=match ($result) {
                'sent' => 'Invitation envoyée par Telegram.',
                'unreachable' => 'Invitation non envoyée : Telegram ne peut pas joindre ce numéro.',
                'not_connected' => 'Invitation non envoyée : reconnectez le compte Telegram dédié.',
                'not_configured', 'unavailable' => 'Invitation non envoyée : configurez le compte Telegram dédié et son logiciel d’envoi.',
                'url_invalid' => 'Invitation non envoyée : configurez une adresse HTTPS accessible aux membres.',
                'rate_limited' => 'Invitation non envoyée : Telegram limite temporairement les envois.',
                default => 'L’envoi Telegram n’a pas pu être confirmé. Vérifiez le compte expéditeur avant de réessayer.',
            };
        }
        return redirect()->route('afree.invite.index')->with('module_status',$status);
    }

    private function invitation(string $token, bool $lock=false): object
    {
        $query=DB::table('base_invitations')->where('token_hash',hash('sha256',$token));
        if ($lock) { $query->lockForUpdate(); }
        $row=$query->first();
        abort_unless($row && !$row->used_at && $row->attempts<5 && Carbon::parse($row->expires_at)->isFuture()
            && DB::table('base_organizations')->where('id',$row->organization_id)->where('active',true)->exists(),
            410,'Cette invitation a expiré, a déjà été utilisée ou est bloquée. Demandez une nouvelle invitation.');
        return $row;
    }

    public function show(Request $r, string $token): Response
    {
        $row=$this->invitation($token);
        return response()->view('afree::identity.enroll',[
            'token'=>$token,
            'verified'=>$r->session()->get('afree_verified_invitation')===(int)$row->id,
        ],200,['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']);
    }

    public function verify(Request $r, string $token): RedirectResponse
    {
        $code=$r->validate(['invitation_code'=>['required','string','regex:/^[0-9]{6}$/D']])['invitation_code'];
        $id=DB::transaction(function() use ($token,$code): ?int {
            $row=$this->invitation($token,true);
            if (!Hash::check($code,$row->code_hash)) {
                DB::table('base_invitations')->where('id',$row->id)->update([
                    'attempts'=>$row->attempts+1,
                    ...($row->attempts>=4 ? ['encrypted_preview'=>null] : []),
                ]);
                return null;
            }
            return (int)$row->id;
        });
        if ($id===null) {
            return redirect()->route('afree.invitation.show',$token)->withErrors(['invitation_code'=>'Ce code est incorrect. Après cinq erreurs, demandez une nouvelle invitation.']);
        }
        $r->session()->regenerate(true);
        $r->session()->put('afree_verified_invitation',$id);
        return redirect()->route('afree.invitation.show',$token);
    }

    public function register(Request $r, string $token): RedirectResponse
    {
        $row=$this->invitation($token);
        abort_unless($r->session()->get('afree_verified_invitation')===(int)$row->id,403,'Vérifiez le code avant de créer le compte.');
        if (is_string($r->input('username'))) { $r->merge(['username'=>strtolower(trim($r->input('username')))]); }
        $data=$r->validate([
            'name'=>['required','string','max:120'],
            'username'=>['required','string','max:60','regex:/^[a-z0-9][a-z0-9._-]*$/D',Rule::unique('base_users')],
            'password'=>['required','string','min:12','max:72','confirmed',function ($attribute,$value,$fail) {
                if (is_string($value) && strlen($value)>72) { $fail('Le mot de passe dépasse la longueur autorisée.'); }
            }],
        ],['username.unique'=>'Cet identifiant est déjà utilisé.','username.regex'=>'Utilisez des lettres sans accent, des chiffres, des points ou des tirets.',
           'password.min'=>'Utilisez au moins douze caractères.','password.confirmed'=>'Confirmez le même mot de passe.']);
        try {
            DB::transaction(function () use ($token,$data): void {
                $row=$this->invitation($token,true);
                $email=$row->channel==='email'?$row->recipient:null;
                if ($email && User::where('email',$email)->exists()) {
                    throw ValidationException::withMessages(['username'=>'Un compte existe déjà pour cette adresse.']);
                }
                $user=new User(['name'=>$data['name'],'email'=>$email,'password'=>$data['password']]);
                $user->username=$data['username'];
                if ($row->channel==='telegram') { $user->contact_phone=$row->recipient; }
                $user->save();
                DB::table('base_roles')->insertOrIgnore(['code'=>'member']);
                DB::table('base_permissions')->insertOrIgnore(['code'=>'afree.home.read']);
                $role=DB::table('base_roles')->where('code','member')->value('id');
                $permission=DB::table('base_permissions')->where('code','afree.home.read')->value('id');
                DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$permission]);
                $m=DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$row->organization_id,'created_at'=>now(),'updated_at'=>now()]);
                DB::table('base_membership_roles')->insert(['membership_id'=>$m,'role_id'=>$role]);
                DB::table('base_invitations')->where('id',$row->id)->update(['used_at'=>now(),'encrypted_preview'=>null]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username'=>'Cet identifiant ou cette adresse est déjà utilisé.']);
        }
        $r->session()->forget('afree_verified_invitation');
        return redirect()->route('login')->with('module_status','Votre compte est prêt. Connectez-vous avec vos identifiants.');
    }
}
