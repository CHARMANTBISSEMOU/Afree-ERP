<?php
declare(strict_types=1);

namespace Afree\Organisation;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Base\Modules\ModuleLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ProfilOrganisationController
{
    private const CURRENCIES = [
        'XAF'=>'Franc CFA (Afrique centrale)', 'XOF'=>'Franc CFA (Afrique de l’Ouest)',
        'CDF'=>'Franc congolais', 'NGN'=>'Naira nigérian', 'GHS'=>'Cedi ghanéen',
        'MAD'=>'Dirham marocain', 'TND'=>'Dinar tunisien', 'ZAR'=>'Rand sud-africain',
        'EUR'=>'Euro', 'USD'=>'Dollar américain', 'GBP'=>'Livre sterling', 'CAD'=>'Dollar canadien',
        'CHF'=>'Franc suisse', 'KES'=>'Shilling kényan', 'GNF'=>'Franc guinéen',
        'RWF'=>'Franc rwandais', 'MGA'=>'Ariary malgache',
    ];

    public function __construct(private OrganizationContext $context) {}

    private function authorize(Request $request, string $permission): string
    {
        $org = $request->attributes->get('organization_id');
        $user = (int) $request->user()->id;
        // Covers workspaces whose first administrator is created after this migration.
        abort_unless($this->context->hasRole($user, $org, 'admin')
            || $this->context->permits($user, $org, $permission)
            || ($permission === 'org.profil.lire' && $this->context->permits($user, $org, 'afree.home.read')), 403);
        return $org;
    }

    public function show(Request $request)
    {
        $org = $this->authorize($request, 'org.profil.lire');
        $uid = (int) $request->user()->id;
        $profile = DB::table('org_profils')->where('organization_id', $org)->first([
            'raison_sociale','numero_identification','adresse','pays','ville','courriel','telephone',
            'devise','latitude','longitude','fichier_logo_id','modifie_le',
        ]);
        $lifecycle = app(ModuleLifecycle::class);
        $links = [];
        foreach ($lifecycle->visible($uid, $org) as $id => $module) {
            foreach ($module['preview']['extensions']['afree_org'] ?? [] as $target) {
                if (isset($module['preview']['tabs'][$target])) {
                    $links[] = ['label'=>$module['preview']['tabs'][$target], 'url'=>route('afree.module.page', [$id,$target])];
                }
            }
        }
        foreach (app(\Afree\Base\Ui\UiExtensionRegistry::class)->extensionsFor('organization.profile.tabs', $uid, $org, $lifecycle->activeModuleIds($org)) as $ext) {
            $links[] = ['id' => $ext->id, 'label' => $ext->label, 'url' => $ext->url()];
        }
        return view('org::profil', [
            'outils' => $links,
            'canInvite' => (app()->environment('local','testing') || app(\Afree\Base\Identity\TelegramOrganizationSettings::class)->enabled($org)) && $this->context->hasRole($uid, $org, 'admin'),
            'profil' => $profile,
            'workspaceKey' => DB::table('base_organizations')->where('id', $org)->value('key'),
            'canEdit' => $this->context->hasRole($uid, $org, 'admin') || $this->context->permits($uid, $org, 'org.profil.modifier'),
            'currencies' => self::CURRENCIES,
        ]);
    }

    public function update(Request $request)
    {
        $org = $this->authorize($request, 'org.profil.modifier');
        $data = $request->validate([
            'raison_sociale' => ['required','string','max:150'],
            'numero_identification' => ['nullable','string','max:50'],
            'adresse' => ['nullable','string','max:255'],
            'pays' => ['nullable','string','max:100'],
            'ville' => ['nullable','string','max:100'],
            'courriel' => ['nullable','email','max:255'],
            'telephone' => ['nullable','string','max:35','regex:/^[+0-9(). \x{00A0}-]+$/u'],
            'devise' => ['required',Rule::in(array_keys(self::CURRENCIES))],
            'latitude' => ['nullable','required_with:longitude','numeric','between:-90,90'],
            'longitude' => ['nullable','required_with:latitude','numeric','between:-180,180'],
            'logo' => ['nullable','file','image','mimetypes:image/jpeg,image/png','max:2048','dimensions:max_width=4096,max_height=4096'],
            'retirer_logo' => ['nullable','boolean'],
        ], [
            'raison_sociale.required' => 'Indiquez le nom officiel de l’organisation.',
            'courriel.email' => 'Vérifiez l’adresse e-mail renseignée.',
            'telephone.regex' => 'Utilisez des chiffres, des espaces et éventuellement le préfixe +.',
            'latitude.required_with' => 'Indiquez aussi la latitude.',
            'longitude.required_with' => 'Indiquez aussi la longitude.',
            'latitude.between' => 'La latitude doit être comprise entre −90 et 90.',
            'longitude.between' => 'La longitude doit être comprise entre −180 et 180.',
            'logo.max' => 'Le logo ne doit pas dépasser 2 Mo.',
            'logo.mimetypes' => 'Choisissez un logo JPG ou PNG.',
        ]);

        $changes = array_replace(array_fill_keys([
            'numero_identification','adresse','pays','ville','courriel','telephone','latitude','longitude',
        ], null), $data);
        unset($changes['logo'], $changes['retirer_logo']);
        if ($logo = $request->file('logo')) {
            $changes += ['fichier_logo_id'=>(string) Str::uuid(), 'logo_mime'=>$logo->getMimeType(), 'logo_encode'=>base64_encode($logo->get())];
        } elseif ($request->boolean('retirer_logo')) {
            $changes += ['fichier_logo_id'=>null,'logo_mime'=>null,'logo_encode'=>null];
        }

        DB::transaction(function () use ($org, $changes): void {
            $id = (string) Str::uuid();
            DB::table('org_profils')->upsert([[
                ...$changes, 'id'=>$id, 'organization_id'=>$org, 'cree_le'=>now(), 'modifie_le'=>now(),
            ]], ['organization_id'], [...array_keys($changes), 'modifie_le']);
            $profileId = DB::table('org_profils')->where('organization_id', $org)->value('id');
            DB::afterCommit(static fn () => event(new OrganizationProfileUpdated($org, $profileId)));
        });
        return redirect()->route('organisation.profil.voir')->with('module_status', 'Fiche Organisation enregistrée.');
    }

    public function reverseGeocode(Request $request)
    {
        $this->authorize($request, 'org.profil.modifier');
        $coords = $request->validate([
            'latitude' => ['required','numeric','between:-90,90'],
            'longitude' => ['required','numeric','between:-180,180'],
        ]);

        try {
            $response = Http::acceptJson()->timeout(6)->connectTimeout(3)
                ->withOptions(['allow_redirects'=>false])
                ->get(config('afree-organisation.reverse_url'), [
                    'lat'=>(float) $coords['latitude'], 'lon'=>(float) $coords['longitude'],
                    'lang'=>'fr', 'limit'=>1,
                ]);
        } catch (ConnectionException) {
            return response()->json(['message'=>'Adresse indisponible. Saisissez-la manuellement.'], 503);
        }
        if (!$response->successful()) {
            return response()->json(['message'=>'Adresse indisponible. Saisissez-la manuellement.'], 503);
        }
        $p = $response->json('features.0.properties');
        if (!is_array($p)) {
            return response()->json(['message'=>'Aucune adresse trouvée à cet endroit.'], 404);
        }
        $field = static fn (string $key): string => is_string($p[$key] ?? null) ? trim($p[$key]) : '';
        $ville = $field('city') ?: ($field('town') ?: ($field('village') ?: $field('municipality')));
        if ($ville === '' && in_array($field('osm_value'), ['city','town','village','hamlet'], true)) {
            $ville = $field('name');
        }
        $rue = $field('street') ?: ($field('osm_key') === 'highway' ? $field('name') : '');
        $ligne = $rue !== '' ? trim($field('housenumber').' '.$rue) : '';
        $adresse = implode(', ', array_unique(array_filter([$ligne, $field('district'), $field('postcode')])));
        $details = [
            'pays' => mb_substr($field('country'), 0, 100),
            'ville' => mb_substr($ville, 0, 100),
            'adresse' => mb_substr($adresse, 0, 255),
        ];
        if (!array_filter($details)) {
            return response()->json(['message'=>'Aucune adresse trouvée à cet endroit.'], 404);
        }
        return response()->json($details)->header('Cache-Control', 'private, no-store');
    }

    public function logo(Request $request)
    {
        $org = $this->authorize($request, 'org.profil.lire');
        $logo = DB::table('org_profils')->where('organization_id', $org)->first(['logo_mime','logo_encode']);
        abort_unless($logo && $logo->logo_encode && in_array($logo->logo_mime, ['image/jpeg','image/png'], true), 404);
        return response(base64_decode($logo->logo_encode, true), 200, [
            'Content-Type'=>$logo->logo_mime, 'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
