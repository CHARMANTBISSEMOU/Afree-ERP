<?php
declare(strict_types=1);
namespace Afree\Base\Identity;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
final class SessionController
{
    public function login(Request $request, OrganizationContext $context): RedirectResponse
    {
        if (!$request->has('identifiant') && $request->has('email')) {
            $request->merge(['identifiant'=>$request->input('email')]);
        }
        $data = $request->validate(['identifiant'=>['required','string','max:255'],'password'=>['required','string','max:1024']], [
            'identifiant.required'=>'Saisissez votre adresse e-mail ou votre nom d’utilisateur.',
            'password.required'=>'Saisissez votre mot de passe.',
        ]);
        $identifier = strtolower(trim($data['identifiant']));
        $field = str_contains($identifier, '@') ? 'email' : 'username';
        $credentials = [$field=>$identifier,'password'=>$data['password']];
        if (!app()->environment('local') || !in_array($request->server('REMOTE_ADDR'), ['127.0.0.1','::1'], true)) {
            $credentials['local_only'] = false;
        }
        if (!Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['identifiant'=>'Adresse e-mail, nom d’utilisateur ou mot de passe incorrect. Vérifiez vos informations et réessayez.']);
        }
        $request->session()->regenerate();
        $id = $context->firstFor((int)$request->user()->id);
        if ($id === null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['identifiant'=>'Aucune entreprise active ne vous est attribuée.']);
        }
        $request->session()->put('organization_id',$id);
        return redirect()->route('afree.home');
    }
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
