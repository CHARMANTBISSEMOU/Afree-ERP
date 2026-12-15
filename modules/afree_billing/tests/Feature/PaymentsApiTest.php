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

        $create = $this->actAs($cashier, $org)
            ->withHeaders(['X-Correlation-Id' => 'corr-api-pay-1'])
            ->postJson('/api/v1/billing/payments', [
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
            ->assertHeader('Location')
            ->assertHeader('X-Correlation-Id', 'corr-api-pay-1')
            ->assertJsonPath('data.amount', 30000)
            ->assertJsonPath('data.allocated_amount', 20000)
            ->assertJsonPath('data.unallocated_amount', 10000)
            ->assertJsonPath('data.unallocated', '10000')
            ->assertJsonPath('meta.replayed', false);

        $paymentId = (string) $create->json('data.id');
        self::assertStringEndsWith('/api/v1/billing/payments/'.$paymentId, (string) $create->headers->get('Location'));

        $this->actAs($reader, $org)->getJson('/api/v1/billing/payments')
            ->assertOk()
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure(['data', 'meta' => ['page', 'per_page', 'total', 'last_page'], 'links' => ['first', 'last', 'prev', 'next']]);

        // Alias conformes à API 4 (method + paid_on)
        $this->actAs($cashier, $org)->postJson('/api/v1/billing/payments', [
            'customer_id' => $customerId,
            'paid_on' => '2026-12-14',
            'method' => 'cash',
            'amount' => 5000,
            'currency' => 'XAF',
            'reference' => '=SUM(A1)',
            'idempotency_key' => 'api-pay-alias-1',
        ])->assertCreated()->assertJsonPath('data.method_code', 'cash');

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
            ->assertHeader('X-Correlation-Id')
            ->assertJsonPath('code', 'billing.payment.overpayment')
            ->assertJsonStructure(['type', 'title', 'status', 'correlation_id', 'code', 'detail']);

        $this->actAs($outsider, $otherOrg)->getJson('/api/v1/billing/payments/'.$paymentId)->assertNotFound();

        $this->actAs($reader, $org)->getJson('/api/v1/billing/receivables?overdue_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', 'FAC-API-01')
            ->assertJsonPath('data.0.balance_amount', 30000)
            ->assertJsonPath('data.0.balance', '30000')
            ->assertJsonPath('meta.total', 1);

        $paymentsCsv = $this->actAs($reader, $org)->get('/api/v1/billing/payments/export')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        self::assertStringContainsString('Date,Client,', (string) $paymentsCsv);
        self::assertStringContainsString("'=SUM(A1)", (string) $paymentsCsv);
        self::assertStringNotContainsString(',=SUM(A1)', (string) $paymentsCsv);

        $this->actAs($outsider, $otherOrg)->get('/api/v1/billing/payments/export')
            ->assertOk();
        $outsiderCsv = (string) $this->actAs($outsider, $otherOrg)->get('/api/v1/billing/payments/export')->getContent();
        self::assertStringNotContainsString('Client API', $outsiderCsv);

        $receivablesCsv = $this->actAs($reader, $org)->get('/api/v1/billing/receivables/export?overdue_only=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        self::assertStringContainsString('Facture,Client,', (string) $receivablesCsv);
        self::assertStringContainsString('FAC-API-01', (string) $receivablesCsv);

        $this->actAs($cashier, $org)->postJson('/api/v1/billing/receivables/detect-overdue')
            ->assertOk()
            ->assertJsonPath('data.published_count', 1);

        $this->actAs($cashier, $org)->postJson('/api/v1/billing/receivables/detect-overdue')
            ->assertOk()
            ->assertJsonPath('data.published_count', 0);
    }

    public function test_unauthenticated_api_request_returns_401_problem_details_with_correlation_id(): void
    {
        $this->getJson('/api/v1/billing/payments')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('X-Correlation-Id')
            ->assertJsonStructure(['type', 'title', 'status', 'correlation_id']);
    }

    public function test_inactive_module_returns_404(): void
    {
        $org = $this->organization(billingActive: false);
        $user = $this->memberWith($org, ['billing.payment.read']);

        $this->actAs($user, $org)->getJson('/api/v1/billing/payments')->assertNotFound();
    }
}
