<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature;

use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BillingPaymentIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_billing_payment_is_counted_once_with_its_initial_allocations(): void
    {
        if (! class_exists(PaymentReceived::class) || ! class_exists(RecordPayment::class)) {
            $this->markTestSkipped('Recette facultative : installer la branche Facturation avec son contrat public.');
        }

        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => $org]);
        foreach (['afree_partners', 'afree_billing'] as $module) {
            $this->activate($org, $module);
        }
        $customer = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $customer, 'organization_id' => $org, 'reference' => 'CLI-TEST',
            'kind' => 'company', 'name' => 'Client de recette', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $first = $this->invoice($org, $customer, 'FAC-1');
        $second = $this->invoice($org, $customer, 'FAC-2');
        $events = [];
        Event::listen(PaymentReceived::class, static function (PaymentReceived $event) use (&$events): void {
            $events[] = $event;
        });

        $this->pay($org, $customer, 'inactive-pilotage', 1000, []);
        $this->assertDatabaseCount('reporting_fact_payments', 0);

        $this->activate($org, 'afree_reports');
        $this->pay($org, $customer, 'split-pilotage', 15000, [
            ['invoice_id' => $first, 'amount' => 6000],
            ['invoice_id' => $second, 'amount' => 7000],
        ]);
        $payment = $events[1];
        $replayed = new PaymentReceived(
            $payment->organizationId, $payment->correlationId, $payment->paymentId,
            $payment->customerId, $payment->amount, $payment->allocatedAmount,
            $payment->unallocatedAmount, $payment->currency, $payment->methodCode,
            $payment->paymentDate, $payment->reference, $payment->idempotencyKey, $payment->allocations,
        );
        self::assertNotSame($payment->eventId, $replayed->eventId);
        event($replayed);
        $this->assertDatabaseCount('reporting_fact_payments', 1);
        $this->assertDatabaseHas('reporting_fact_payments', [
            'payment_id' => $payment->paymentId, 'invoice_id' => null, 'amount' => 15000,
        ]);
        $this->assertDatabaseCount('reporting_fact_payment_allocations', 2);
        $this->assertDatabaseHas('reporting_fact_payment_allocations', [
            'payment_id' => $payment->paymentId, 'invoice_id' => $first, 'amount' => 6000,
        ]);
        $this->assertDatabaseHas('reporting_fact_payment_allocations', [
            'payment_id' => $payment->paymentId, 'invoice_id' => $second, 'amount' => 7000,
        ]);

        $this->pay($org, $customer, 'single-pilotage', 3000, [['invoice_id' => $first, 'amount' => 2000]]);
        $this->pay($org, $customer, 'unallocated-pilotage', 1000, []);
        $this->pay($org, $customer, 'fully-allocated-pilotage', 1200, [['invoice_id' => $first, 'amount' => 1200]]);
        $this->assertDatabaseHas('reporting_fact_payments', ['invoice_id' => $first, 'amount' => 1200]);
        $this->assertDatabaseHas('reporting_fact_payments', ['invoice_id' => null, 'amount' => 3000]);
        $this->assertDatabaseHas('reporting_fact_payments', ['invoice_id' => null, 'amount' => 1000]);
        $this->assertDatabaseCount('reporting_fact_payments', 4);
        $this->assertDatabaseCount('reporting_fact_payment_allocations', 4);
        self::assertSame(20200, (int) DB::table('reporting_fact_payments')->sum('amount'));
        self::assertSame(9200, (int) DB::table('reporting_fact_payment_allocations')->where('invoice_id', $first)->sum('amount'));
    }

    private function activate(string $org, string $module): void
    {
        DB::table('base_module_installations')->insert([
            'organization_id' => $org, 'module_id' => $module, 'state' => 'active', 'manifest' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function invoice(string $org, string $customer, string $number): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_invoices')->insert([
            'id' => $id, 'organization_id' => $org, 'customer_id' => $customer, 'source' => 'manual',
            'number' => $number, 'status' => 'issued', 'customer_name' => 'Client de recette', 'currency' => 'XAF',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'subtotal_amount' => 50000,
            'tax_amount' => 0, 'total_amount' => 50000, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function pay(string $org, string $customer, string $key, int $amount, array $allocations): void
    {
        $this->app->make(RecordPayment::class)->handle(
            organizationId: $org, customerId: $customer, paymentDate: '2026-12-13',
            methodCode: 'cash', amount: $amount, currency: 'XAF', reference: null,
            idempotencyKey: $key, correlationId: $key, allocations: $allocations,
        );
    }
}
