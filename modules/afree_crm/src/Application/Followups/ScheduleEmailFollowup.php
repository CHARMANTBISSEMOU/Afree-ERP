<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Followups;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Programme une relance e-mail unique pour un prospect de l'organisation active.
 *
 * - Stocke toujours l'échéance en UTC.
 * - Exige un prospect actif (non disqualifié) avec une adresse e-mail valide.
 * - Utilise une clé d'envoi unique (`send_key`) par organisation pour empêcher les doublons.
 */
final class ScheduleEmailFollowup
{
    public function handle(
        string $organizationId,
        string $leadId,
        int $actorUserId,
        string $subject,
        string $body,
        Carbon $scheduledAtUtc,
        ?string $sendKey = null,
    ): string {
        $lead = DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->where('id', $leadId)
            ->first(['id', 'email', 'status']);

        if ($lead === null) {
            throw new DomainException('Prospect introuvable dans cette organisation.');
        }

        if ($lead->status === 'disqualified') {
            throw new DomainException('Impossible de programmer une relance pour un prospect disqualifié.');
        }

        $email = is_string($lead->email) ? trim($lead->email) : '';
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Une adresse e-mail valide sur la fiche prospect est requise.');
        }

        $key = $sendKey !== null && trim($sendKey) !== ''
            ? trim($sendKey)
            : 'crm:followup:'.$leadId.':'.Str::uuid();

        $existing = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)
            ->where('send_key', $key)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();
        $now = Carbon::now('UTC');

        DB::table('crm_scheduled_followups')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'lead_id' => $leadId,
            'created_by' => $actorUserId,
            'recipient_email' => $email,
            'subject' => trim($subject),
            'body' => trim($body),
            'scheduled_at' => $scheduledAtUtc->copy()->setTimezone('UTC'),
            'status' => 'scheduled',
            'send_key' => $key,
            'attempts' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }
}
