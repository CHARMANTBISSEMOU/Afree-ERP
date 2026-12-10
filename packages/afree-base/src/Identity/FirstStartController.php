<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class FirstStartController
{
    public function login(Request $request): View|RedirectResponse
    {
        if ($this->isLocal($request) && $this->isEmpty()) {
            return redirect()->route('afree.first-start');
        }

        return view('afree::login');
    }

    public function show(Request $request): View
    {
        abort_unless($this->isLocal($request) && $this->isEmpty(), 404);

        return view('afree::first-start');
    }

    public function create(Request $request): RedirectResponse
    {
        abort_unless($this->isLocal($request) && $this->isEmpty(), 404);
        $data = $request->validate([
            'workspace' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{1,60}$/'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Choisissez un mot de passe ne dépassant pas 72 octets, sans caractère nul.');
                }
            }],
        ], [], ['workspace' => 'identifiant de l’entreprise', 'name' => 'nom', 'email' => 'adresse e-mail']);

        [$user, $organization] = DB::transaction(function () use ($data): array {
            if (DB::connection()->getDriverName() === 'pgsql') {
                // Serialize first-start submissions hitting the same empty database.
                DB::select('select pg_advisory_xact_lock(1479923167)');
            }
            abort_unless($this->isEmpty(), 404);

            $organization = (string) Str::uuid();
            DB::table('base_organizations')->insert([
                'id' => $organization, 'key' => $data['workspace'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $user = User::create([
                'name' => $data['name'], 'email' => strtolower($data['email']), 'password' => $data['password'],
            ]);
            $member = DB::table('base_memberships')->insertGetId([
                'user_id' => $user->id, 'organization_id' => $organization, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('base_roles')->insertOrIgnore(['code' => 'admin']);
            $role = DB::table('base_roles')->where('code', 'admin')->value('id');
            DB::table('base_membership_roles')->insert(['membership_id' => $member, 'role_id' => $role]);
            foreach (['afree.home.read', 'afree.modules.manage'] as $code) {
                DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
                $permission = DB::table('base_permissions')->where('code', $code)->value('id');
                DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }

            return [$user, $organization];
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('organization_id', $organization);

        return redirect()->route('afree.home');
    }

    private function isLocal(Request $request): bool
    {
        return app()->environment('local', 'testing')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['127.0.0.1', 'localhost', '[::1]', '::1'], true);
    }

    private function isEmpty(): bool
    {
        return !User::query()->exists() && !DB::table('base_organizations')->exists();
    }
}
