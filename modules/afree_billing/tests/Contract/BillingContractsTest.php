<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Contract;

use Afree\Base\Modules\ManifestRegistry;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Dto\CustomerReceivablesTotals;
use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Database\Factories\BillingPaymentFactory;
use Afree\Billing\Tests\Doubles\FakePaymentQuery;
use Afree\Billing\Tests\Doubles\FakeReceivablesQuery;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BillingContractsTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_manifest_and_composer_declare_same_provider_and_load_order(): void
    {
        $root = dirname(__DIR__, 4).'/modules';
        $manifests = (new ManifestRegistry)->discover($root);

        self::assertArrayHasKey('afree_billing', $manifests);
        $billing = $manifests['afree_billing'];
        self::assertSame('billing_', $billing['table_prefix']);
        self::assertSame('Afree\\Billing\\BillingServiceProvider', $billing['provider']);

        $composer = json_decode((string) file_get_contents($root.'/afree_billing/composer.json'), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame([$billing['provider']], $composer['extra']['laravel']['providers']);

        $order = (new ManifestRegistry)->installationOrder($manifests);
        self::assertLessThan(
            array_search('afree_billing', $order, true),
            array_search('afree_partners', $order, true),
        );
    }

    public function test_payment_and_receivables_queries_isolate_organizations_and_compute_totals(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $custA = $this->createCustomer($orgA, 'Client Contract');

        $inv1 = $this->createInvoice($orgA, $custA, [
            'number' => 'FAC-001',
            'total_amount' => 50000,
            'due_date' => '2026-12-01',
        ]);
        $inv2 = $this->createInvoice($orgA, $custA, [
            'number' => 'FAC-002',
            'total_amount' => 15000,
            'due_date' => '2026-12-20',
        ]);

        $recorded = app(RecordPayment::class)->handle(
            organizationId: $orgA,
            customerId: $custA,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 25000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'contract-key-1',
            allocations: [['invoice_id' => (string) $inv1->id, 'amount' => 20000]],
        );

        $payId = $recorded['payment']->id;
        $payments = app(PaymentQuery::class);
        $receivables = app(ReceivablesQuery::class);

        self::assertNotNull($payments->findById($orgA, $payId));
        self::assertNull($payments->findById($orgB, $payId));
        self::assertNotNull($payments->findByIdempotencyKey($orgA, 'contract-key-1'));
        self::assertNull($payments->findByIdempotencyKey($orgB, 'contract-key-1'));
        self::assertSame(20000, $payments->totalPaidForInvoice($orgA, (string) $inv1->id));
        self::assertSame(0, $payments->totalPaidForInvoice($orgB, (string) $inv1->id));
        self::assertCount(1, $payments->listForInvoice($orgA, (string) $inv1->id));
        self::assertCount(1, $payments->listForCustomer($orgA, $custA));

        self::assertCount(2, $receivables->listOpenReceivables($orgA, $custA, '2026-12-13'));
        $overdue = $receivables->listOverdue($orgA, '2026-12-13');
        self::assertCount(1, $overdue);
        self::assertSame('FAC-001', $overdue[0]->invoiceNumber);
        self::assertSame(12, $overdue[0]->daysOverdue);

        $totals = $receivables->customerTotals($orgA, $custA, 'XAF', '2026-12-13');
        self::assertSame(2, $totals->openInvoicesCount);
        self::assertSame(1, $totals->overdueInvoicesCount);
        self::assertSame(65000, $totals->totalBilledAmount);
        self::assertSame(20000, $totals->totalPaidAmount);
        self::assertSame(45000, $totals->totalOutstandingAmount);
        self::assertSame(30000, $totals->totalOverdueAmount);
        self::assertSame(5000, $totals->unallocatedCreditAmount);
        self::assertSame(45000, $receivables->organizationOutstandingTotal($orgA, 'XAF'));
        self::assertSame(0, $receivables->organizationOutstandingTotal($orgB, 'XAF'));
        self::assertNotEmpty($inv2->id);
    }

    public function test_contract_doubles_isolate_organizations_and_translations_load(): void
    {
        $orgA = (string) Str::uuid7();
        $orgB = (string) Str::uuid7();
        $custId = (string) Str::uuid7();
        $invId = (string) Str::uuid7();
        $payId = (string) Str::uuid7();

        $fakePayments = new FakePaymentQuery;
        $fakePayments->put(new PaymentSummary(
            id: $payId,
            organizationId: $orgA,
            customerId: $custId,
            customerName: 'Client Faux',
            customerReference: 'CLI-1',
            paymentDate: '2026-12-15',
            methodCode: 'cash',
            methodLabel: 'Espèces',
            amount: 30000,
            allocatedAmount: 20000,
            unallocatedAmount: 10000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'fake-key-1',
            recordedAt: '2026-12-15T10:00:00.000000Z',
            allocations: [
                new PaymentAllocationSummary(
                    allocationId: (string) Str::uuid7(),
                    paymentId: $payId,
                    invoiceId: $invId,
                    invoiceNumber: 'FAC-FAKE-01',
                    amount: 20000,
                    allocatedAt: '2026-12-15T10:00:00.000000Z',
                ),
            ],
        ));

        self::assertNotNull($fakePayments->findById($orgA, $payId));
        self::assertNull($fakePayments->findById($orgB, $payId));
        self::assertSame(20000, $fakePayments->totalPaidForInvoice($orgA, $invId));
        self::assertSame(0, $fakePayments->totalPaidForInvoice($orgB, $invId));
        self::assertCount(1, $fakePayments->listForCustomer($orgA, $custId));
        self::assertCount(0, $fakePayments->listForCustomer($orgB, $custId));

        $fakeReceivables = new FakeReceivablesQuery;
        $fakeReceivables->putReceivable(new ReceivableSummary(
            invoiceId: $invId,
            organizationId: $orgA,
            invoiceNumber: 'FAC-FAKE-01',
            customerId: $custId,
            customerName: 'Client Faux',
            customerReference: 'CLI-1',
            currency: 'XAF',
            status: 'partially_paid',
            totalAmount: 50000,
            paidAmount: 20000,
            balanceAmount: 30000,
            issueDate: '2026-12-01',
            dueDate: '2026-12-10',
            isOverdue: false,
            daysOverdue: 0,
        ));
        $fakeReceivables->putUnallocatedCredit($orgA, $custId, 'XAF', 10000);

        $overdue = $fakeReceivables->listOverdue($orgA, '2026-12-15');
        self::assertCount(1, $overdue);
        self::assertSame(5, $overdue[0]->daysOverdue);
        self::assertSame([], $fakeReceivables->listOverdue($orgB, '2026-12-15'));

        $totals = $fakeReceivables->customerTotals($orgA, $custId, 'XAF', '2026-12-15');
        self::assertInstanceOf(CustomerReceivablesTotals::class, $totals);
        self::assertSame(30000, $totals->totalOutstandingAmount);
        self::assertSame(10000, $totals->unallocatedCreditAmount);

        $sample = BillingPaymentFactory::sample($orgA, $custId, ['amount' => 12500]);
        self::assertSame($orgA, $sample['organization_id']);
        self::assertSame(12500, $sample['unallocated_amount']);

        self::assertSame('Paiements clients', __('billing::payments.title', locale: 'fr'));
        self::assertSame('Customer payments', __('billing::payments.title', locale: 'en'));
    }
}
