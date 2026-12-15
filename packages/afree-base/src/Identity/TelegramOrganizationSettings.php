<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class TelegramOrganizationSettings
{
    public function read(string $org): ?array
    {
        $encrypted = DB::table('base_delivery_settings')->where('organization_id', $org)->value('encrypted_config');
        $configuration = $encrypted ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : [];
        return $configuration['telegram_account'] ?? null;
    }

    public function update(string $org, callable $update): void
    {
        DB::transaction(function () use ($org, $update): void {
            DB::table('base_organizations')->where('id', $org)->lockForUpdate()->firstOrFail();
            $encrypted = DB::table('base_delivery_settings')->where('organization_id', $org)->value('encrypted_config');
            $configuration = $encrypted ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : [];
            $configuration['telegram_account'] = $update($configuration['telegram_account'] ?? []);
            DB::table('base_delivery_settings')->upsert([[
                'organization_id' => $org,
                'encrypted_config' => Crypt::encryptString(json_encode($configuration, JSON_THROW_ON_ERROR)),
                'updated_at' => now(),
            ]], ['organization_id'], ['encrypted_config', 'updated_at']);
        });
    }

    public function transport(string $org, array $settings): array
    {
        $privateName = hash_hmac('sha256', $org.':'.$settings['api_id'].':'.$settings['api_hash'], (string) config('app.key'));
        return array_replace(config('invitations.telegram'), $settings, [
            'session' => storage_path('app/private/telegram/'.$privateName.'.session'),
        ]);
    }

    public function enabled(string $org): bool
    {
        return (bool) ($this->read($org)['enabled'] ?? config('invitations.telegram.enabled'));
    }
}
