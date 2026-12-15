<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers;

use Afree\Crm\Application\Followups\EmailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class EmailSettingsController
{
    public function edit(Request $request, EmailSettings $settings): View
    {
        $organization = $request->attributes->get('organization_id');
        $profiles = $settings->profiles($organization);

        return view('crm::settings.email', [
            'profiles' => array_map(static fn (array $profile) => $profile['label'], $profiles),
            'senders' => array_unique(array_merge([], ...array_column($profiles, 'senders'))),
            'saved' => $settings->saved($organization),
            'ready' => $settings->resolve($organization) !== null,
        ]);
    }

    public function update(Request $request, EmailSettings $settings): RedirectResponse
    {
        $organization = $request->attributes->get('organization_id');
        $profiles = $settings->profiles($organization);
        $input = $request->only(['profile', 'from_email', 'reply_to']);
        $profile = $input['profile'] ?? null;
        $senders = is_string($profile) ? ($profiles[$profile]['senders'] ?? []) : [];

        $validator = Validator::make($input, [
            'profile' => ['bail', 'required', 'string', 'max:64', Rule::in(array_keys($profiles))],
            'from_email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', Rule::in($senders)],
            'reply_to' => ['bail', 'nullable', 'string', 'max:254', 'email:rfc'],
        ], [
            'profile.*' => 'Choisissez un profil autorisé pour cette organisation.',
            'from_email.*' => 'Choisissez un expéditeur autorisé pour ce profil.',
            'reply_to.*' => 'Saisissez une adresse de réponse valide.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('crm.settings.email.edit')->withErrors($validator);
        }

        $data = $validator->validated();
        DB::table('crm_email_settings')->upsert([[
            'organization_id' => $organization,
            'profile' => $data['profile'],
            'from_email' => $data['from_email'],
            'reply_to' => $data['reply_to'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['organization_id'], ['profile', 'from_email', 'reply_to', 'updated_at']);

        return redirect()->route('crm.settings.email.edit')->with('status', 'Paramètres d’envoi enregistrés.');
    }
}
