<?php
declare(strict_types=1);
namespace Afree\Base\Identity;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
final class ProfileController
{
    public function settings(Request $r,OrganizationContext $context): View
    {
        $user=$r->user();
        $org=$r->attributes->get('organization_id');
        $lifecycle=app(\Afree\Base\Modules\ModuleLifecycle::class);
        $active=array_values(array_filter($lifecycle->activeModuleIds($org),fn(string $module): bool =>
            $context->permits((int)$user->id,$org,$lifecycle::permission($module))));
        $extensions=app(\Afree\Base\Ui\UiExtensionRegistry::class)->extensionsFor('account.profile.actions',(int)$user->id,$org,$active);
        // A personal shortcut must satisfy the same explicit grant as its destination.
        $extensions=array_values(array_filter($extensions,fn(\Afree\Base\Ui\UiExtension $extension): bool =>
            $extension->permission===null || $context->permits((int)$user->id,$org,$extension->permission)));
        return view('afree::identity.settings',['profile'=>$user,'extensions'=>$extensions,'hasPhoto'=>\Illuminate\Support\Facades\DB::table('base_profile_photos')->where('user_id',$user->id)->exists(),'roles'=>$context->roleLabels((int)$user->id,$r->attributes->get('organization_id'))]);
    }
    public function email(Request $r): View
    {
        return view('afree::identity.email',['profile'=>$r->user()]);
    }

    public function save(Request $r): RedirectResponse
    {
        $user=$r->user();
        if (is_string($r->input('email'))) { $r->merge(['email'=>strtolower(trim($r->input('email')))]); }
        if (is_string($r->input('contact_phone'))) {
            $phone=preg_replace('/[\s().-]+/u','',$r->input('contact_phone'));
            if (is_string($phone) && str_starts_with($phone,'00')) { $phone='+'.substr($phone,2); }
            $r->merge(['contact_phone'=>$phone===''?null:$phone]);
        }
        $emailOnly=$r->routeIs('afree.profile.email.save');
        $data=$r->validate([
            'email'=>[$emailOnly?'required':'sometimes','required','email','max:255',Rule::unique('base_users','email')->ignore($user->id)],
            'contact_phone'=>['nullable','string','regex:/^\+[1-9][0-9]{6,14}$/D'],
            'email_notifications'=>['sometimes','boolean'],
            'current_password'=>['nullable','string','max:1024'],
        ],[
            'email.required'=>'Indiquez une adresse e-mail.',
            'email.email'=>'Indiquez une adresse e-mail valide.',
            'email.unique'=>'Cette adresse e-mail est déjà utilisée.',
            'contact_phone.regex'=>'Indiquez le numéro avec son indicatif international, en commençant par +.',
        ]);
        if (isset($data['email']) && $data['email']!==$user->email) {
            if (!isset($data['current_password']) || !Hash::check($data['current_password'],$user->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password'=>'Saisissez votre mot de passe actuel pour modifier l’adresse e-mail.']);
            }
            $user->email=$data['email'];
            $user->email_verified_at=null;
        }
        if (!$emailOnly) {
            if (($data['email_notifications']??false) && !$user->email) {
                throw ValidationException::withMessages(['email_notifications'=>'Ajoutez une adresse e-mail avant d’activer les notifications.']);
            }
            $user->contact_phone=$data['contact_phone']??null;
            $user->email_notifications=(bool)($data['email_notifications']??false);
        }
        try { $user->save(); }
        catch (UniqueConstraintViolationException) { throw ValidationException::withMessages(['email'=>'Cette adresse e-mail est déjà utilisée.']); }
        return redirect()->route('afree.profile.settings')->with('module_status','Paramètres enregistrés.');
    }
}
