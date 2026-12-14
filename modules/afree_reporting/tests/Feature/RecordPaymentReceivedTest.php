<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RecordPaymentReceivedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_event_is_recorded_only_once(): void
    {
        $event = $this->payment(15000);

        event($event);
        event($event);

        $this->assertDatabaseCount('reporting_fact_payments', 1);
        $this->assertDatabaseCount('reporting_ingestion_traces', 1);
    }

    public function test_a_failed_fact_leaves_no_trace(): void
    {
        $event = $this->payment(500);
        Schema::drop('reporting_fact_payment_allocations');
        Schema::drop('reporting_fact_payments');

        try {
            event($event);
            $this->fail('Une erreur SQL était attendue.');
        } catch (QueryException) {
        }

        $this->assertDatabaseCount('reporting_ingestion_traces', 0);
    }

    public function test_ticket_29_a_replayed_payment_is_counted_once(): void
    {
        $organization = (string) Str::uuid();
        $invoice = (string) Str::uuid();
        $event = $this->payment(15000, $organization, $invoice);

        event($event);
        event($this->payment(15000, $organization, $invoice, $event->paymentId));

        $this->assertSame(15000, $this->total($organization, $invoice));
    }

    public function test_ticket_29_a_second_real_payment_is_added(): void
    {
        $organization = (string) Str::uuid();
        $invoice = (string) Str::uuid();
        $first = $this->payment(15000, $organization, $invoice);

        event($first);
        event($this->payment(15000, $organization, $invoice, $first->paymentId));
        event($this->payment(5000, $organization, $invoice));

        $this->assertSame(20000, $this->total($organization, $invoice));
        $this->assertDatabaseCount('reporting_fact_payments', 2);
    }

    private function total(string $organization, string $invoice): int
    {
        return (int) DB::table('reporting_fact_payments')
            ->where('organization_id', $organization)
            ->where('invoice_id', $invoice)
            ->sum('amount');
    }

    private function payment(int $amount, ?string $organization = null, ?string $invoice = null, ?string $paymentId = null): FakePaymentReceived
    {
        return new FakePaymentReceived(
            (string) Str::uuid(),
            $organization ?? (string) Str::uuid(),
            $paymentId ?? (string) Str::uuid(),
            $invoice ?? (string) Str::uuid(),
            $amount,
            'XAF',
            '2026-12-13 10:00:00',
        );
    }
}
