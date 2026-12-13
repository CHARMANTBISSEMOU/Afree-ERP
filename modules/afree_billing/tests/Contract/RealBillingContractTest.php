<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Contract;

use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RealBillingContractTest extends TestCase
{
    use PaymentAndReceivablesContractScenarios;
    use RefreshDatabase;

    protected function paymentQuery(): PaymentQuery
    {
        return app(PaymentQuery::class);
    }

    protected function receivablesQuery(): ReceivablesQuery
    {
        return app(ReceivablesQuery::class);
    }

    protected function seedPayment(
        string $organizationId,
        string $paymentId,
        string $customerId,
        string $customerName,
        int $amount,
        string $currency,
        string $idempotencyKey,
        array $allocations,
    ): void {
        $allocated = array_sum(array_column($allocations, 'amount'));
        BillingPayment::query()->create([
            'id' => $paymentId,
            'organization_id' => $organizationId,
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'method_code' => 'cash',
            'payment_date' => '2026-12-13',
            'amount' => $amount,
            'allocated_amount' => $allocated,
            'unallocated_amount' => $amount - $allocated,
            'currency' => $currency,
            'idempotency_key' => $idempotencyKey,
        ]);

        foreach ($allocations as $alloc) {
            BillingPaymentAllocation::query()->create([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'payment_id' => $paymentId,
                'invoice_id' => $alloc['invoice_id'],
                'amount' => $alloc['amount'],
                'allocated_at' => now(),
            ]);
        }
    }

    protected function seedReceivable(
        string $organizationId,
        string $invoiceId,
        string $invoiceNumber,
        string $customerId,
        string $customerName,
        string $currency,
        string $status,
        int $totalAmount,
        int $paidAmount,
        string $dueDate,
    ): void {
        DB::table('base_organizations')->insertOrIgnore([
            'id' => $organizationId,
            'key' => $organizationId,
        ]);

        BillingInvoice::query()->create([
            'id' => $invoiceId,
            'organization_id' => $organizationId,
            'invoice_number' => $invoiceNumber,
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'source' => 'manual',
            'currency' => $currency,
            'status' => $status,
            'subtotal_amount' => $totalAmount,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'credit_note_amount' => 0,
            'balance_amount' => max(0, $totalAmount - $paidAmount),
            'issued_at' => now()->subDays(10),
            'due_date' => $dueDate,
        ]);
    }
}
