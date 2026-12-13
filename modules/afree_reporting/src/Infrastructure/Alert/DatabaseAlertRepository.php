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

        // L'index unique (organization_id, dedup_key) garantit l'absence de doublon, même si deux traitements arrivent en même temps.
        $inserted = DB::table('reporting_alerts')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $candidate->organizationId,
            'rule_code' => $candidate->ruleCode,
            'source_id' => $candidate->sourceId,
            'dedup_key' => $candidate->dedupKey(),
            'message' => $candidate->message,
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 1;
    }
}
