<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Illuminate\Support\Facades\Process;

final class TelegramInvitationDelivery
{
    public static function validPublicUrl(string $url): bool
    {
        if (preg_match('/[\s\\\\]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if (($parts['scheme'] ?? '') !== 'https'
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/\.(localhost|local|internal|test|invalid)$/D', $host)
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: []))) {
            return false;
        }

        return true;
    }

    public static function localOrigin(): ?string
    {
        $origin = request()->getSchemeAndHttpHost();
        return app()->environment('local') && self::isLocalUrl($origin)
            && in_array(request()->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true) ? $origin : null;
    }

    public static function isLocalUrl(string $url): bool
    {
        return (bool) preg_match('~^http://(?:127\.0\.0\.1|localhost)(?::[0-9]{1,5})?/?$~iD', $url);
    }

    public function send(string $org, string $recipient, string $token, string $code): string
    {
        $store = app(TelegramOrganizationSettings::class);
        $settings = $store->read($org);
        $cfg = $settings === null ? config('invitations.telegram') : $store->transport($org, $settings);
        $url = rtrim((string) $cfg['public_url'], '/');
        if (self::isLocalUrl($url) && ($local = self::localOrigin()) !== null) {
            $url = $local;
        } elseif (!self::validPublicUrl($url)) {
            return 'url_invalid';
        }

        if (!ctype_digit((string) $cfg['api_id']) || (int) $cfg['api_id'] < 1
            || !preg_match('/^[a-f0-9]{32}$/iD', (string) $cfg['api_hash'])
            || !is_string($cfg['python']) || $cfg['python'] === ''
            || !is_string($cfg['session']) || $cfg['session'] === '') {
            return 'not_configured';
        }

        if (!ctype_digit((string) $cfg['account_id']) || (int) $cfg['account_id'] < 1) {
            return 'not_connected';
        }

        $link = $url.route('afree.invitation.show', $token, absolute: false);

        try {
            $result = Process::timeout(20)->env([
                'AFREE_TELEGRAM_API_ID' => (string) $cfg['api_id'],
                'AFREE_TELEGRAM_API_HASH' => (string) $cfg['api_hash'],
                'AFREE_TELEGRAM_ACCOUNT_ID' => (string) $cfg['account_id'],
                'AFREE_TELEGRAM_SESSION' => $cfg['session'],
            ])->input(json_encode([
                'phone' => $recipient,
                'link' => $link,
                'code' => $code,
                ...(!empty($cfg['auth_session']) ? ['session' => $cfg['auth_session']] : []),
            ], JSON_THROW_ON_ERROR))->run([$cfg['python'], base_path('scripts/telegram_invitation.py'), 'send']);

            $status = trim($result->output());
            if ($result->successful() && in_array($status, ['sent', 'unreachable', 'not_connected', 'rate_limited', 'unavailable', 'unknown'], true)) {
                return $status;
            }
        } catch (\Exception) {
            // Do not log the process input: it contains an active invitation.
        }

        return 'unknown';
    }
}
