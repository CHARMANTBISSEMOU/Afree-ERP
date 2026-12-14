<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Reporting\Testing\FakeInvoiceIssued;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RecordInvoiceIssuedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_event_is_recorded_only_once(): void
    {
        $event = $this->fakeEvent();

        event($event);
        event($event);

        $this->assertDatabaseCount('reporting_fact_invoices', 1);
        $this->assertDatabaseCount('reporting_ingestion_traces', 1);
    }

    public function test_a_failed_fact_leaves_no_trace(): void
    {
        $event = $this->fakeEvent();
        Schema::drop('reporting_fact_invoices');

        try {
            event($event);
            $this->fail('Une erreur SQL était attendue.');
        } catch (QueryException) {
        }

        $this->assertDatabaseCount('reporting_ingestion_traces', 0);
    }

    private function fakeEvent(): FakeInvoiceIssued
    {
        return new FakeInvoiceIssued(
            (string) Str::uuid(),
            (string) Str::uuid(),
            (string) Str::uuid(),
            15000,
            'XAF',
            '2026-12-13 10:00:00',
        );
    }
}
