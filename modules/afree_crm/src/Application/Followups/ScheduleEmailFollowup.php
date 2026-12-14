<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Followups;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ScheduleEmailFollowup
{
    /** @return array{id: string, created: bool} */
    public function handle(
        string $organizationId,
        string $leadId,
        int $actorUserId,
        string $subject,
        string $body,
        Carbon $scheduledAtUtc,
        string $sendKey,
    ): array {
        $scheduledAt = $scheduledAtUtc->copy()->utc()->format('Y-m-d H:i:s');
        $subject = trim($subject);
        $body = trim($body);
        $existing = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)->where('send_key', $sendKey);

        if (($row = $existing->first()) !== null) {
            return $this->replay($row, $leadId, $actorUserId, $subject, $body, $scheduledAt);
        }

        $leadQuery = DB::table('crm_leads')->where('organization_id', $organizationId)->where('id', $leadId);
        $lead = $leadQuery->first(['email', 'status', 'email_followup_opted_out']);
        if ($lead === null || $lead->status === 'disqualified') {
            throw new DomainException('Prospect introuvable ou disqualifié.');
        }
        if ($lead->email_followup_opted_out) {
            throw new DomainException('Ce prospect s’oppose aux relances e-mail.');
        }
        $email = trim((string) $lead->email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Une adresse e-mail valide sur la fiche prospect est requise.');
        }

        $id = (string) Str::uuid();
        $now = Carbon::now('UTC')->format('Y-m-d H:i:s');
        // The unique organization/key index arbitrates concurrent requests. The source
        // query also rechecks eligibility at insertion, without updating a prior request.
        // PostgreSQL otherwise resolves standalone SELECT parameters as text.
        $columns = DB::connection()->getDriverName() === 'pgsql'
            ? 'CAST(? AS uuid), organization_id, id, CAST(? AS bigint), ?, ?, ?, CAST(? AS timestamp), ?, ?, CAST(? AS timestamp), CAST(? AS timestamp)'
            : '?, organization_id, id, ?, ?, ?, ?, ?, ?, ?, ?, ?';
        $inserted = DB::table('crm_scheduled_followups')->insertOrIgnoreUsing(
            ['id', 'organization_id', 'lead_id', 'created_by', 'recipient_email', 'subject', 'body',
                'scheduled_at', 'status', 'send_key', 'created_at', 'updated_at'],
            $leadQuery->where('email_followup_opted_out', false)
                ->where('status', '!=', 'disqualified')->where('email', $lead->email)
                ->selectRaw($columns,
                    [$id, $actorUserId, $email, $subject, $body, $scheduledAt, 'scheduled', $sendKey, $now, $now]),
        );
        if ($inserted === 1) {
            return ['id' => $id, 'created' => true];
        }
        if (($row = $existing->first()) !== null) {
            return $this->replay($row, $leadId, $actorUserId, $subject, $body, $scheduledAt);
        }

        throw new DomainException('La fiche du prospect a changé. Vérifiez l’adresse et l’opposition avant de réessayer.');
    }

    /** @return array{id: string, created: bool} */
    private function replay(object $row, string $leadId, int $actor, string $subject, string $body, string $scheduledAt): array
    {
        if ($row->lead_id !== $leadId || (int) $row->created_by !== $actor
            || $row->subject !== $subject || $row->body !== $body || $row->scheduled_at !== $scheduledAt) {
            throw new FollowupKeyConflict('Cette clé est déjà utilisée pour une autre programmation.');
        }

        return ['id' => (string) $row->id, 'created' => false];
    }
}
