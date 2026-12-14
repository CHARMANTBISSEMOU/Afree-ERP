<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporting_alerts', function (Blueprint $t): void {
            $t->string('active_key', 190)->nullable();
        });

        // Les alertes déjà ouvertes ou prises en compte restent actives.
        DB::table('reporting_alerts')
            ->whereIn('status', ['open', 'acknowledged'])
            ->update(['active_key' => DB::raw('dedup_key')]);

        Schema::table('reporting_alerts', function (Blueprint $t): void {
            $t->dropUnique('reporting_alerts_org_dedup_unique');
            $t->unique(['organization_id', 'active_key'], 'reporting_alerts_org_active_unique');
        });
    }

    public function down(): void
    {
        // L'ancien index n'autorise qu'une ligne par clé : on garde la plus récente.
        $seen = [];
        $stale = [];
        $rows = DB::table('reporting_alerts')
            ->orderByDesc('created_at')
            ->get(['id', 'organization_id', 'dedup_key']);

        foreach ($rows as $row) {
            $key = $row->organization_id.'|'.$row->dedup_key;
            if (isset($seen[$key])) {
                $stale[] = $row->id;

                continue;
            }
            $seen[$key] = true;
        }

        foreach (array_chunk($stale, 500) as $ids) {
            DB::table('reporting_alerts')->whereIn('id', $ids)->delete();
        }

        Schema::table('reporting_alerts', function (Blueprint $t): void {
            $t->dropUnique('reporting_alerts_org_active_unique');
            $t->unique(['organization_id', 'dedup_key'], 'reporting_alerts_org_dedup_unique');
        });

        Schema::table('reporting_alerts', function (Blueprint $t): void {
            $t->dropColumn('active_key');
        });
    }
};