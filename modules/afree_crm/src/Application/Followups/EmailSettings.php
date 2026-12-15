<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Followups;

use Illuminate\Support\Facades\DB;

final class EmailSettings
{
    /** @return array<string, array{label: string, mailer: string, senders: list<string>}> */
    public function profiles(string $organizationId): array
    {
        $profiles = [];
        foreach (config('crm.email_profiles', []) as $id => $profile) {
            $senders = $profile['senders'][$organizationId] ?? [];
            $mailer = $profile['mailer'] ?? null;
            if ($senders === [] || ! is_string($mailer) || ! $this->approvedMailer($mailer)) {
                continue;
            }

            $profiles[$id] = [
                'label' => $profile['label'],
                'mailer' => $mailer,
                'senders' => $senders,
            ];
        }

        return $profiles;
    }

    public function saved(string $organizationId): ?object
    {
        return DB::table('crm_email_settings')->where('organization_id', $organizationId)
            ->first(['profile', 'from_email', 'reply_to']);
    }

    public function resolve(string $organizationId): ?array
    {
        $settings = $this->saved($organizationId);
        if ($settings === null) {
            return null;
        }

        $profile = $this->profiles($organizationId)[$settings->profile] ?? null;
        if ($profile === null || ! in_array($settings->from_email, $profile['senders'], true)) {
            return null;
        }

        return ['mailer' => $profile['mailer'], 'from' => $settings->from_email, 'reply_to' => $settings->reply_to];
    }

    private function approvedMailer(string $name): bool
    {
        $mailer = config('mail.mailers.'.$name, []);
        $transport = $mailer['transport'] ?? null;
        if (app()->environment('testing') && $transport === 'array') {
            return true;
        }
        if (in_array($transport, ['ses', 'ses-v2', 'postmark', 'resend'], true)) {
            return true;
        }

        // URL overrides could replace the reviewed host, port, or TLS options.
        return $transport === 'smtp'
            && empty($mailer['url'])
            && ! empty($mailer['host'])
            && filter_var($mailer['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false
            && filter_var($mailer['verify_peer'] ?? true, FILTER_VALIDATE_BOOL)
            && (($mailer['scheme'] ?? null) === 'smtps'
                || (($mailer['scheme'] ?? null) === 'smtp'
                    && ($mailer['require_tls'] ?? false) === true
                    && ($mailer['auto_tls'] ?? true) === true));
    }
}
