<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Exceptions\CurrencyMismatchException;
use Afree\Billing\Contracts\Exceptions\CustomerMismatchException;
use Afree\Billing\Contracts\Exceptions\DuplicatePaymentException;
use Afree\Billing\Contracts\Exceptions\InvalidPaymentException;
use Afree\Billing\Contracts\Exceptions\InvoiceNotPayableException;
use Afree\Billing\Contracts\Exceptions\OverpaymentException;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Impute tout ou partie du reste disponible d'un paiement existant sur une ou plusieurs factures.
 */
final class AllocatePayment
{
    public function __construct(private readonly EloquentPaymentQuery $paymentQuery) {}

    /**
     * @param  list<array{invoice_id: string, amount: int}>  $allocations
     */
    public function handle(
        string $organizationId,
        string $paymentId,
        array $allocations,
        ?int $actorUserId = null,
        ?string $correlationId = null,
    ): PaymentSummary {
        if ($allocations === []) {
            throw new InvalidPaymentException('Sélectionnez au moins une facture à imputer.');
        }

        $normalized = [];
        $totalToAllocate = 0;
        foreach ($allocations as $item) {
            $invoiceId = trim((string) ($item['invoice_id'] ?? ''));
            $amount = (int) ($item['amount'] ?? 0);

            if ($invoiceId === '') {
                throw new InvalidPaymentException('Identifiant de facture manquant.');
            }
            if ($amount <= 0) {
                throw new InvalidPaymentException('Chaque montant à imputer doit être strictement positif.');
            }
            if (isset($normalized[$invoiceId])) {
                throw new InvalidPaymentException('La facture '.$invoiceId.' est en double dans la demande.');
            }

            $normalized[$invoiceId] = $amount;
            $totalToAllocate += $amount;
        }

        $correlationId = ($correlationId !== null && trim($correlationId) !== '')
            ? trim($correlationId)
            : (string) Str::uuid7();

        return DB::transaction(function () use (
            $organizationId,
            $paymentId,
            $normalized,
            $totalToAllocate,
            $actorUserId,
            $correlationId,
        ): PaymentSummary {
            /** @var BillingPayment|null $payment */
            $payment = BillingPayment::query()
                ->where('organization_id', $organizationId)
                ->where('id', $paymentId)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                throw new InvalidPaymentException('Paiement introuvable dans cette organisation.');
            }

            if ($totalToAllocate > (int) $payment->unallocated_amount) {
                throw new OverpaymentException(
                    'La somme demandée dépasse le reste disponible du paiement.',
                    requestedAmount: $totalToAllocate,
                    availableAmount: (int) $payment->unallocated_amount,
                );
            }

            $invoiceIds = array_keys($normalized);
            sort($invoiceIds);

            $alreadyAllocated = BillingPaymentAllocation::query()
                ->where('organization_id', $organizationId)
                ->where('payment_id', $payment->id)
                ->whereIn('invoice_id', $invoiceIds)
                ->pluck('invoice_id')
                ->all();

            if ($alreadyAllocated !== []) {
                throw new DuplicatePaymentException(
                    (string) $payment->idempotency_key,
                    (string) $payment->id,
                    'Ce paiement comporte déjà une imputation sur la facture '.$alreadyAllocated[0].'.',
                );
            }

            $invoices = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->whereIn('id', $invoiceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $now = now();
            $paidEvents = [];

            foreach ($normalized as $invoiceId => $allocAmount) {
                /** @var BillingInvoice|null $invoice */
                $invoice = $invoices->get($invoiceId);
                if ($invoice === null) {
                    throw new InvalidPaymentException('Facture introuvable dans cette organisation : '.$invoiceId);
                }
                if ((string) $invoice->customer_id !== (string) $payment->customer_id) {
                    throw new CustomerMismatchException(
                        (string) $payment->customer_id,
                        (string) $invoice->customer_id,
                        'La facture '.($invoice->invoice_number ?? $invoice->id).' appartient à un autre client.',
                    );
                }
                if (strtoupper((string) $invoice->currency) !== strtoupper((string) $payment->currency)) {
                    throw new CurrencyMismatchException(
                        (string) $payment->currency,
                        (string) $invoice->currency,
                    );
                }

                $status = InvoiceStatus::tryFrom((string) $invoice->status);
                if ($status === null || ! $status->isPayable() || (int) $invoice->balance_amount <= 0) {
                    throw new InvoiceNotPayableException(
                        (string) $invoice->id,
                        (string) $invoice->status,
                        'La facture '.($invoice->invoice_number ?? $invoice->id).' ne peut plus recevoir d’imputation.',
                    );
                }

                if ($allocAmount > (int) $invoice->balance_amount) {
                    throw new OverpaymentException(
                        'Le montant imputé dépasse le solde restant dû de la facture '.($invoice->invoice_number ?? $invoice->id).'.',
                        invoiceId: (string) $invoice->id,
                        requestedAmount: $allocAmount,
                        availableAmount: (int) $invoice->balance_amount,
                    );
                }

                $allocation = new BillingPaymentAllocation;
                $allocation->id = (string) Str::uuid7();
                $allocation->organization_id = $organizationId;
                $allocation->payment_id = $payment->id;
                $allocation->invoice_id = $invoice->id;
                $allocation->amount = $allocAmount;
                $allocation->allocated_by = $actorUserId;
                $allocation->allocated_at = $now;
                $allocation->save();

                $paidSum = (int) BillingPaymentAllocation::query()
                    ->where('organization_id', $organizationId)
                    ->where('invoice_id', $invoice->id)
                    ->sum('amount');

                $netPayable = max(0, (int) $invoice->total_amount - (int) $invoice->credit_note_amount);
                $newBalance = max(0, $netPayable - $paidSum);
                $newStatus = InvoiceStatus::resolveForAmounts(
                    (int) $invoice->total_amount,
                    $paidSum,
                    (int) $invoice->credit_note_amount,
                );

                $invoice->paid_amount = $paidSum;
                $invoice->balance_amount = $newBalance;
                $invoice->status = $newStatus->value;
                if ($newStatus === InvoiceStatus::Paid && $invoice->paid_at === null) {
                    $invoice->paid_at = $now;
                }
                $invoice->save();

                if ($newStatus === InvoiceStatus::Paid) {
                    $paidEvents[] = new InvoicePaid(
                        organizationId: $organizationId,
                        correlationId: $correlationId,
                        invoiceId: (string) $invoice->id,
                        invoiceNumber: (string) ($invoice->invoice_number ?? $invoice->id),
                        customerId: (string) $invoice->customer_id,
                        totalAmount: (int) $invoice->total_amount,
                        paidAmount: $paidSum,
                        currency: (string) $payment->currency,
                        paymentId: (string) $payment->id,
                        paidAt: ($invoice->paid_at ?? $now)->copy()->utc()->toIso8601ZuluString('microsecond'),
                    );
                }
            }

            $allocatedSum = (int) BillingPaymentAllocation::query()
                ->where('organization_id', $organizationId)
                ->where('payment_id', $payment->id)
                ->sum('amount');

            $payment->allocated_amount = $allocatedSum;
            $payment->unallocated_amount = max(0, (int) $payment->amount - $allocatedSum);
            $payment->save();

            foreach ($paidEvents as $paidEvent) {
                event($paidEvent);
            }

            $payment->load(['method', 'allocations.invoice']);

            return $this->paymentQuery->toSummary($payment);
        }, 3);
    }
}
