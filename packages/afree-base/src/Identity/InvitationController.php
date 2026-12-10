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
        // The manual delivery preview is only enabled for the local demo.
        abort_unless(app()->environment('local','testing'),503);
        return $org;
    }

    public function index(Request $r, OrganizationContext $ctx): Response
    {
        $this->office($r,$ctx);
        return response()->view('afree::identity.invite',['delivery'=>$r->session()->get('invitation_delivery')],200,[
            'Cache-Control'=>'private, no-store',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }

    public function invite(Request $r, OrganizationContext $ctx): RedirectResponse
    {
        $org=$this->office($r,$ctx);
        $channel=$r->validate(['channel'=>['required',Rule::in(['email','telegram'])]])['channel'];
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
        DB::table('base_invitations')->insert([
            'organization_id'=>$org,'inviter_id'=>$r->user()->id,'channel'=>$channel,'recipient'=>$recipient,
            'token_hash'=>hash('sha256',$token),'code_hash'=>Hash::make($code),'expires_at'=>now()->addHours(24),'created_at'=>now(),
        ]);
        return redirect()->route('afree.invite.index')->with('invitation_delivery',[
            'url'=>route('afree.invitation.show',$token),'code'=>$code,
        ]);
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
                DB::table('base_invitations')->where('id',$row->id)->increment('attempts');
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
                DB::table('base_invitations')->where('id',$row->id)->update(['used_at'=>now()]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username'=>'Cet identifiant ou cette adresse est déjà utilisé.']);
        }
        $r->session()->forget('afree_verified_invitation');
        return redirect()->route('login')->with('module_status','Votre compte est prêt. Connectez-vous avec vos identifiants.');
    }
}