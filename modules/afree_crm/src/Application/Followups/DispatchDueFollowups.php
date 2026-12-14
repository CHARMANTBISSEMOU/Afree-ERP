<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Followups;

use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Traite les relances e-mail arrivées à échéance (`scheduled_at <= now UTC`).
 *
 * - Prise en charge atomique (`scheduled` -> `processing`) : un rejeu ou un second worker
 *   ne renvoie jamais un message déjà pris en charge.
 * - Vérifie avant l'envoi que le prospect est toujours actif dans l'organisation et que
 *   son adresse e-mail n'a pas changé depuis la programmation.
 * - N'enregistre jamais le contenu des messages dans les erreurs/journaux.
 */
final class DispatchDueFollowups
{
    public function __construct(private readonly EmailSettings $emailSettings) {}

    /** @return array{sent: int, failed: int, skipped: int} */
    public function handle(?string $organizationId = null): array
    {
        $now = Carbon::now('UTC');

        $query = DB::table('crm_scheduled_followups')
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', $now)
            ->orderBy('scheduled_at');

        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        $dueIds = $query->pluck('id')->all();
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($dueIds as $id) {
            $outcome = $this->processOne((string) $id);
            $counts[$outcome]++;
        }

        return $counts;
    }

    private function processOne(string $followupId): string
    {
        $now = Carbon::now('UTC');

        // Prise en charge atomique : empêche tout double envoi concurrent ou rejeu.
        $claimed = DB::table('crm_scheduled_followups')
            ->where('id', $followupId)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', $now)
            ->update([
                'status' => 'processing',
                'attempts' => DB::raw('attempts + 1'),
                'processing_started_at' => $now,
                'updated_at' => $now,
            ]);

        if ($claimed !== 1) {
            return 'skipped';
        }

        $followup = DB::table('crm_scheduled_followups')->where('id', $followupId)->first();
        if ($followup === null) {
            return 'skipped';
        }

        $lead = DB::table('crm_leads')
            ->where('organization_id', $followup->organization_id)
            ->where('id', $followup->lead_id)
            ->first(['id', 'email', 'status']);

        if ($lead === null || $lead->status === 'disqualified') {
            $this->markFailed($followupId, 'Prospect introuvable ou disqualifié au moment de l’envoi.');

            return 'failed';
        }

        $currentEmail = is_string($lead->email) ? mb_strtolower(trim($lead->email)) : '';
        $scheduledEmail = mb_strtolower(trim((string) $followup->recipient_email));
        if ($currentEmail === '' || $currentEmail !== $scheduledEmail) {
            $this->markFailed($followupId, 'L’adresse e-mail du prospect a changé depuis la programmation.');

            return 'failed';
        }

        try {
            $settings = $this->emailSettings->resolve((string) $followup->organization_id);
            if ($settings === null) {
                $this->markFailed($followupId, 'Le transport e-mail de cette organisation doit être configuré.');

                return 'failed';
            }

            if (DB::table('crm_leads')->where('organization_id', $followup->organization_id)
                ->where('id', $followup->lead_id)->where('email_followup_opted_out', true)->exists()) {
                $this->markFailed($followupId, 'Le prospect s’oppose aux relances e-mail.');

                return 'failed';
            }

            $sent = Mail::mailer($settings['mailer'])->raw((string) $followup->body, function (Message $message) use ($followup, $settings): void {
                $message->from($settings['from']);
                $message->getHeaders()->remove('Reply-To');
                if ($settings['reply_to'] !== null) {
                    $message->replyTo($settings['reply_to']);
                }
                $message->to((string) $followup->recipient_email)
                    ->subject((string) $followup->subject);
                $message->getHeaders()->addTextHeader('X-Afree-Send-Key', (string) $followup->send_key);
            });

            if ($sent === null) {
                $this->markFailed($followupId, 'Le transport e-mail n’a pas confirmé la prise en charge.');

                return 'failed';
            }

            $reference = $sent->getMessageId() ?: (string) $followup->send_key;
            $sentAt = Carbon::now('UTC');

            DB::table('crm_scheduled_followups')
                ->where('id', $followupId)
                ->update([
                    'status' => 'sent',
                    'sent_at' => $sentAt,
                    'transport_reference' => mb_substr($reference, 0, 190),
                    'last_error' => null,
                    'updated_at' => $sentAt,
                ]);

            return 'sent';
        } catch (Throwable) {
            $this->markFailed($followupId, 'Échec du transport e-mail. Vérifiez le profil de l’organisation.');

            return 'failed';
        }
    }

    private function markFailed(string $followupId, string $error): void
    {
        DB::table('crm_scheduled_followups')
            ->where('id', $followupId)
            ->update([
                'status' => 'failed',
                'last_error' => mb_substr($error, 0, 500),
                'updated_at' => Carbon::now('UTC'),
            ]);
    }
}
