<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class IngestionPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_thousand_payments_and_their_replays_stay_exact_and_fast(): void
    {
        $organization = (string) Str::uuid();
        $events = [];
        for ($i = 0; $i < 1000; $i++) {
            $events[] = new FakePaymentReceived(
                (string) Str::uuid(), $organization, (string) Str::uuid(), (string) Str::uuid(),
                100, 'XAF', '2026-12-13 10:00:00',
            );
        }

        $start = hrtime(true);
        foreach ([...$events, ...$events] as $event) {
            event($event);
        }
        $seconds = (hrtime(true) - $start) / 1e9;
        fwrite(STDERR, sprintf("\n2000 notifications traitées en %.2f s\n", $seconds));

        $this->assertDatabaseCount('reporting_fact_payments', 1000);
        $this->assertDatabaseCount('reporting_ingestion_traces', 1000);
        $this->assertSame(100000, (int) DB::table('reporting_fact_payments')->sum('amount'));
        // Seuil large : il détecte une dérive grave, pas les écarts entre machines.
        $this->assertLessThan(60, $seconds);
    }
}
