<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Process;

final class TelegramWebConnectionController
{
    public const PENDING = 'afree.telegram_connection';

    public function connect(Request $request, OrganizationContext $ctx, TelegramOrganizationSettings $store): RedirectResponse
    {
        $org = $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($ctx->hasRole($userId, $org, 'admin'), 403);
        abort_unless($request->isSecure() || TelegramInvitationDelivery::localOrigin() !== null, 403);
        $data = $request->validate([
            'step' => ['required', 'in:phone,code,password,cancel'],
            'telegram_phone' => ['required_if:step,phone', 'nullable', 'regex:/^\+[1-9][0-9]{6,14}$/D'],
            'telegram_login_code' => ['required_if:step,code', 'nullable', 'regex:/^[0-9]{4,8}$/D'],
            'telegram_2fa_password' => ['required_if:step,password', 'nullable', 'string', 'max:256'],
        ]);

        if ($data['step'] === 'cancel') {
            $request->session()->forget(self::PENDING);
            return redirect()->route('afree.admin.channels');
        }
        $settings = $store->read($org);
        if (!isset($settings['api_id'], $settings['api_hash'])) {
            return $this->feedback('Enregistrez d’abord l’API ID et l’API Hash.');
        }
        $signature = hash('sha256', $settings['api_id'].':'.$settings['api_hash']);
        $step = $data['step'];
        $pending = null;
        if ($step !== 'phone') {
            $pending = $this->pending($request, $org, $userId, $signature);
            if (!$pending || $pending['step'] !== $step || $pending['attempts'] >= 5) {
                $request->session()->forget(self::PENDING);
                return $this->feedback('La demande a expiré. Demandez un nouveau code.');
            }
            $pending['attempts']++;
            $request->session()->put(self::PENDING, Crypt::encryptString(json_encode($pending, JSON_THROW_ON_ERROR)));
        } else {
            $request->session()->forget(self::PENDING);
        }
        $payload = [
            'step' => $step,
            'phone' => $pending['phone'] ?? $data['telegram_phone'],
            'session' => $pending['session'] ?? null,
            'code_hash' => $pending['code_hash'] ?? null,
            'code' => $data['telegram_login_code'] ?? null,
            'password' => $data['telegram_2fa_password'] ?? null,
        ];
        $result = $this->run($store->transport($org, $settings), $payload);
        $status = $result['status'] ?? 'failed';
        if (($step === 'phone' && $status === 'code' && $this->validSecret($result['code_hash'] ?? null))
            || ($step === 'code' && $status === 'password')) {
            if (!$this->validSecret($result['session'] ?? null)) {
                return $this->feedback('Telegram n’a pas pu préparer la connexion.');
            }
            $request->session()->put(self::PENDING, Crypt::encryptString(json_encode([
                'org' => $org, 'user' => $userId, 'signature' => $signature,
                'step' => $status, 'phone' => $payload['phone'],
                'session' => $result['session'], 'code_hash' => $result['code_hash'] ?? null,
                'expires' => $pending['expires'] ?? now()->addMinutes(5)->timestamp,
                'attempts' => 0,
            ], JSON_THROW_ON_ERROR)));
            return $this->feedback($status === 'code' ? 'Saisissez le code reçu dans Telegram.' : 'Telegram demande votre mot de passe de vérification en deux étapes.');
        }

        if (in_array($step, ['code', 'password'], true) && $status === 'connected'
            && preg_match('/^[1-9][0-9]{0,18}$/D', (string) ($result['account_id'] ?? ''))
            && $this->validSecret($result['session'] ?? null)) {
            $request->session()->forget(self::PENDING);
            $saved = false;
            $store->update($org, function (array $current) use ($settings, $result, &$saved): array {
                if (($current['api_id'] ?? null) === $settings['api_id'] && ($current['api_hash'] ?? null) === $settings['api_hash']) {
                    $current['account_id'] = $result['account_id'];
                    $current['auth_session'] = $result['session'];
                    $saved = true;
                }
                return $current;
            });

            return $this->feedback($saved ? 'Compte Telegram expéditeur associé. Aucun message d’invitation envoyé.' : 'Les réglages ont changé. Relancez la connexion.');
        }
        if ($status === 'expired') {
            $request->session()->forget(self::PENDING);
        }
        return $this->feedback(match ($status) {
            'bad_api' => 'Telegram a refusé les identifiants de l’API. Vérifiez l’API ID et l’API Hash.',
            'bad_phone' => 'Telegram a refusé ce numéro.',
            'bad_code' => 'Code Telegram incorrect.',
            'bad_password' => 'Mot de passe de vérification incorrect.',
            'expired' => 'Le code Telegram a expiré. Demandez un nouveau code.',
            'limited' => 'Telegram limite les tentatives. Réessayez plus tard.',
            'unavailable' => 'Le composant Telegram manque sur le serveur.',
            default => 'Connexion non confirmée par Telegram.',
        });
    }

    public function pending(Request $request, string $org, int $user, ?string $signature = null): ?array
    {
        try {
            $value = $request->session()->get(self::PENDING);
            $pending = $value ? json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR) : [];
            if (($pending['org'] ?? null) === $org && ($pending['user'] ?? null) === $user
                && ($pending['expires'] ?? 0) > now()->timestamp
                && ($signature === null || $signature === ($pending['signature'] ?? null))) {
                return $pending;
            }
        } catch (\Exception) {
            // An expired or invalid session cannot be reused.
        }

        return null;
    }

    private function validSecret(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= 2048;
    }

    private function run(array $cfg, array $payload): array
    {
        try {
            $result = Process::timeout(18)->env([
                'AFREE_TELEGRAM_API_ID' => (string) $cfg['api_id'],
                'AFREE_TELEGRAM_API_HASH' => $cfg['api_hash'],
            ])->input(json_encode($payload, JSON_THROW_ON_ERROR))
                ->run([$cfg['python'], base_path('scripts/telegram_connect.py')]);

            return $result->successful() ? json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR) : [];
        } catch (\Exception) {
            // Never render or log stderr, credentials, or process input.
            return [];
        }
    }

    private function feedback(string $message): RedirectResponse
    {
        return redirect()->route('afree.admin.channels')->with('module_status', $message);
    }
}
