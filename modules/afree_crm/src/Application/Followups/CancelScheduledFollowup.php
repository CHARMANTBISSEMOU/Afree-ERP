<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Followups;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Annule atomiquement une relance e-mail tant qu'elle est encore à l'état « scheduled ».
 *
 * Une relance déjà prise en charge (`processing`), envoyée (`sent`) ou en échec (`failed`)
 * ne peut plus être annulée.
 */
final class CancelScheduledFollowup
{
    public function handle(string $organizationId, string $followupId, int $actorUserId): bool
    {
        $now = Carbon::now('UTC');

        $updated = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)
            ->where('id', $followupId)
            ->where('status', 'scheduled')
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => $now,
                'cancelled_by' => $actorUserId,
                'updated_at' => $now,
            ]);

        return $updated === 1;
    }
}
