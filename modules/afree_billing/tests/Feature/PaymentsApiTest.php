<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PaymentsApiTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_api_records_replays_allocates_and_returns_problem_details(): void
    {
        $org = $this->organization();
        $otherOrg = $this->organization();
        $customerId = $this->createCustomer($org, 'Client API');
        $invoice = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-API-01',
            'total_amount' => 50000,
            'due_date' => now()->subDays(4)->toDateString(),
        ]);

        $reader = $this->memberWith($org, ['billing.payment.read']);
        $this->declarePermission('billing.payment.create');
        $cashier = $this->memberWith($org, ['billing.payment.read', 'billing.payment.create']);
        $outsider = $this->memberWith($otherOrg, ['billing.payment.read', 'billing.payment.create']);

        $this->actAs($reader, $org)->getJson('/api/v1/billing/payments')->assertOk();
        $this->actAs($reader, $org)->postJson('/api/v1/billing/payments', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-13',
            'method_code' => 'cash',
            'amount' => 20000,
            'currency' => 'XAF',
            'idempotency_key' => 'api-reader-forbidden',
        ])->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');

        $create = $this->actAs($cashier, $org)->postJson('/api/v1/billing/payments', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-13',
            'method_code' => 'mobile_money',
            'amount' => 30000,
            'currency' => 'XAF',
            'reference' => 'OM-2026-100',
            'idempotency_key' => 'api-pay-1',
            'allocations' => [
                ['invoice_id' => (string) $invoice->id, 'amount' => 20000],
            ],
        ]);
        $create->assertCreated()
            ->assertJsonPath('data.amount', 30000)
            ->assertJsonPath('data.allocated_amount', 20000)
            ->assertJsonPath('data.unallocated_amount', 10000)
            ->assertJsonPath('meta.replayed', false);

        $paymentId = (string) $create->json('data.id');

        $this->actAs($cashier, $org)
            ->withHeaders(['Idempotency-Key' => 'api-pay-1'])
            ->postJson('/api/v1/billing/payments', [
                'customer_id' => $customerId,
                'payment_date' => '2026-12-13',
                'method_code' => 'mobile_money',
                'amount' => 30000,
                'currency' => 'XAF',
                'reference' => 'OM-2026-100',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $paymentId)
            ->assertJsonPath('meta.replayed', true);

        $this->actAs($cashier, $org)->postJson('/api/v1/billing/payments', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-13',
            'method_code' => 'cash',
            'amount' => 40000,
            'currency' => 'XAF',
            'idempotency_key' => 'api-pay-over',
            'allocations' => [
                ['invoice_id' => (string) $invoice->id, 'amount' => 40000],
            ],
        ])->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'billing.payment.overpayment');

        $this->actAs($outsider, $otherOrg)->getJson('/api/v1/billing/payments/'.$paymentId)->assertNotFound();

        $this->actAs($reader, $org)->getJson('/api/v1/billing/receivables?overdue_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', 'FAC-API-01')
            ->assertJsonPath('data.0.balance_amount', 30000);

        $this->actAs($cashier, $org)->postJson('/api/v1/billing/receivables/detect-overdue')
            ->assertOk()
            ->assertJsonPath('data.published_count', 1);

        $this->actAs($cashier, $org)->postJson('/api/v1/billing/receivables/detect-overdue')
            ->assertOk()
            ->assertJsonPath('data.published_count', 0);
    }

    public function test_inactive_module_returns_404(): void
    {
        $org = $this->organization(billingActive: false);
        $user = $this->memberWith($org, ['billing.payment.read']);

        $this->actAs($user, $org)->getJson('/api/v1/billing/payments')->assertNotFound();
    }
}
