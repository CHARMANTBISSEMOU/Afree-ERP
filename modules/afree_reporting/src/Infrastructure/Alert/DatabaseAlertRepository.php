<?php

declare(strict_types=1);

namespace Afree\Reporting\Infrastructure\Alert;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Domain\Alert\AlertRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DatabaseAlertRepository implements AlertRepository
{
    public function createIfAbsent(AlertCandidate $candidate): bool
    {
        $now = now();

        // L'index unique (organization_id, active_key) interdit deux alertes actives pour la même clé,
        // même si deux traitements arrivent en même temps. Une alerte clôturée n'a plus d'active_key.
        $inserted = DB::table('reporting_alerts')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $candidate->organizationId,
            'rule_code' => $candidate->ruleCode,
            'source_id' => $candidate->sourceId,
            'dedup_key' => $candidate->dedupKey(),
            'active_key' => $candidate->dedupKey(),
            'message' => $candidate->message,
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 1;
    }

    public function close(string $organizationId, string $ruleCode, string $sourceId): bool
    {
        $updated = DB::table('reporting_alerts')
            ->where('organization_id', $organizationId)
            ->where('active_key', AlertCandidate::keyFor($ruleCode, $sourceId))
            ->update([
                'status' => 'closed',
                'active_key' => null,
                'updated_at' => now(),
            ]);

        return $updated === 1;
    }
}