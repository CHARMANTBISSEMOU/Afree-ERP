<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Application\CreditNote\IssueCreditNote;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CreditNoteTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_issues_an_idempotent_credit_note_and_updates_invoice_balance(): void
    {
        $organization = $this->organization();
        $customer = $this->createCustomer($organization);
        $invoice = $this->createInvoice($organization, $customer, ['total_amount' => 50000]);
        $service = app(IssueCreditNote::class);

        $first = $service->handle($organization, (string) $invoice->id, 12000, 'Erreur de quantité', 'credit-001');
        $replay = $service->handle($organization, (string) $invoice->id, 12000, 'Erreur de quantité', 'credit-001');

        self::assertFalse($first['replayed']);
        self::assertTrue($replay['replayed']);
        self::assertSame($first['credit_note']->id, $replay['credit_note']->id);
        self::assertSame('AV-'.now()->year.'-000001', $first['credit_note']->number);
        self::assertSame('partially_credited', $invoice->fresh()->status);
        self::assertSame(38000, $invoice->fresh()->computedBalanceAmount());
        self::assertSame(1, DB::table('billing_credit_notes')->where('invoice_id', $invoice->id)->count());
    }

    public function test_credit_notes_cannot_exceed_invoice_total_or_cross_organizations(): void
    {
        $organization = $this->organization();
        $otherOrganization = $this->organization();
        $customer = $this->createCustomer($organization);
        $invoice = $this->createInvoice($organization, $customer, ['total_amount' => 50000]);
        $service = app(IssueCreditNote::class);

        try {
            $service->handle($organization, (string) $invoice->id, 50001, 'Correction excessive', 'credit-over');
            self::fail('Un avoir supérieur au total de la facture doit être refusé.');
        } catch (BillingException $exception) {
            self::assertSame(409, $exception->httpStatus());
        }

        try {
            $service->handle($otherOrganization, (string) $invoice->id, 1000, 'Autre organisation', 'credit-cross-org');
            self::fail('Une facture d’une autre organisation doit rester invisible.');
        } catch (BillingException $exception) {
            self::assertSame(BillingException::CODE_INVOICE_NOT_FOUND, $exception->errorCode());
        }

        self::assertSame(0, DB::table('billing_credit_notes')->count());
    }

    public function test_payment_cannot_consume_an_amount_already_credited(): void
    {
        $organization = $this->organization();
        $customer = $this->createCustomer($organization);
        $invoice = $this->createInvoice($organization, $customer, ['total_amount' => 50000]);
        app(IssueCreditNote::class)->handle($organization, (string) $invoice->id, 30000, 'Retour partiel', 'credit-002');

        try {
            app(RecordPayment::class)->handle(
                organizationId: $organization,
                customerId: $customer,
                paymentDate: now()->toDateString(),
                methodCode: 'cash',
                amount: 21000,
                currency: 'XAF',
                reference: null,
                idempotencyKey: 'payment-over-credit',
                allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 21000]],
            );
            self::fail('Un paiement ne peut pas dépasser le solde après avoirs.');
        } catch (BillingException $exception) {
            self::assertSame(BillingException::CODE_OVERPAYMENT, $exception->errorCode());
            self::assertSame(20000, $exception->context['available']);
        }
    }
}
