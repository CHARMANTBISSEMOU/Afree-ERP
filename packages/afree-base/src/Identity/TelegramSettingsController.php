<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class TelegramSettingsController
{
    public function save(Request $request, OrganizationContext $ctx, TelegramOrganizationSettings $settings): RedirectResponse
    {
        $org = $request->attributes->get('organization_id');
        abort_unless($ctx->hasRole((int) $request->user()->id, $org, 'admin'), 403);
        $data = $request->validate([
            'telegram_api_id' => ['required', 'integer', 'between:1,2147483647'],
            'telegram_api_hash' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/iD'],
            'telegram_public_url' => ['nullable', 'required_if:telegram_active,1,true', 'string', 'max:255', function ($field, $value, $fail): void {
                if (!TelegramInvitationDelivery::validPublicUrl($value)
                    && !(TelegramInvitationDelivery::localOrigin() && TelegramInvitationDelivery::isLocalUrl($value))) {
                    $fail('Saisissez une adresse HTTPS accessible aux destinataires ou utilisez l’adresse de test sur ce PC.');
                }
            }],
            'telegram_active' => ['sometimes', 'boolean'],
        ], ['telegram_api_hash.regex' => 'Le secret API Hash doit contenir 32 caractères hexadécimaux.']);

        $settings->update($org, function (array $previous) use ($data, $request): array {
            $id = (string) $data['telegram_api_id'];
            $hash = strtolower($data['telegram_api_hash'] ?? $previous['api_hash'] ?? '');
            if ($hash === '' || ($id !== ($previous['api_id'] ?? '') && !isset($data['telegram_api_hash']))) {
                throw ValidationException::withMessages(['telegram_api_hash' => 'Saisissez le secret API Hash correspondant à cet API ID.']);
            }
            $sameAccount = $id === ($previous['api_id'] ?? null) && $hash === ($previous['api_hash'] ?? null);

            return [
                'api_id' => $id,
                'api_hash' => $hash,
                'public_url' => rtrim($data['telegram_public_url'] ?? '', '/'),
                'enabled' => $request->boolean('telegram_active'),
                'account_id' => $sameAccount ? ($previous['account_id'] ?? null) : null,
                'auth_session' => $sameAccount ? ($previous['auth_session'] ?? null) : null,
            ];
        });

        return redirect()->route('afree.admin.channels')->with('module_status', 'Paramètres Telegram enregistrés. Aucun message envoyé.');
    }
}
