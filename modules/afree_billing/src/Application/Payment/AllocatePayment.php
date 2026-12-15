<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Impute tout ou partie du reste disponible d'un paiement existant sur des factures ouvertes. */
final class AllocatePayment
{
    public function __construct(private readonly EloquentPaymentQuery $paymentQuery) {}

    /** @param list<array{invoice_id: string, amount: int}> $allocations */
    public function handle(
        string $organizationId,
        string $paymentId,
        array $allocations,
        ?int $actorUserId = null,
        ?string $correlationId = null,
    ): PaymentSummary {
        if ($allocations === []) {
            throw BillingException::invalid('Sélectionnez au moins une facture à imputer.');
        }

        $normalized = [];
        $totalToAllocate = 0;
        foreach ($allocations as $item) {
            $invoiceId = trim((string) ($item['invoice_id'] ?? ''));
            $amount = (int) ($item['amount'] ?? 0);

            if ($invoiceId === '') {
                throw BillingException::invalid('Identifiant de facture manquant.');
            }
            if ($amount <= 0) {
                throw BillingException::invalid('Chaque montant à imputer doit être strictement positif.');
            }
            if (isset($normalized[$invoiceId])) {
                throw BillingException::invalid('La facture '.$invoiceId.' est en double dans la demande.');
            }

            $normalized[$invoiceId] = $amount;
            $totalToAllocate += $amount;
        }

        $corrId = $correlationId !== null && trim($correlationId) !== '' ? trim($correlationId) : (string) Str::uuid7();

        return DB::transaction(function () use (
            $organizationId,
            $paymentId,
            $normalized,
            $totalToAllocate,
            $actorUserId,
            $corrId,
        ): PaymentSummary {
            /** @var BillingPayment|null $payment */
            $payment = BillingPayment::query()
                ->where('organization_id', $organizationId)
                ->where('id', $paymentId)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                throw BillingException::invalid('Paiement introuvable dans cette organisation.');
            }

            if ($totalToAllocate > (int) $payment->unallocated_amount) {
                throw BillingException::overpayment(
                    'La somme demandée dépasse le reste disponible du paiement.',
                    requested: $totalToAllocate,
                    available: (int) $payment->unallocated_amount,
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
                throw BillingException::duplicate(
                    'Ce paiement comporte déjà une imputation sur la facture '.$alreadyAllocated[0].'.',
                    (string) $payment->idempotency_key,
                    (string) $payment->id,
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
                    throw BillingException::invalid('Facture introuvable dans cette organisation : '.$invoiceId);
                }
                if ((string) $invoice->customer_id !== (string) $payment->customer_id) {
                    throw BillingException::customerMismatch(
                        (string) $payment->customer_id,
                        (string) $invoice->customer_id,
                        'La facture '.($invoice->number ?? $invoice->id).' appartient à un autre client.',
                    );
                }
                if (strtoupper((string) $invoice->currency) !== strtoupper((string) $payment->currency)) {
                    throw BillingException::currencyMismatch(
                        (string) $payment->currency,
                        (string) $invoice->currency,
                        'La devise de la facture ne correspond pas à celle du paiement.',
                    );
                }

                $paidBefore = (int) BillingPaymentAllocation::query()
                    ->where('organization_id', $organizationId)
                    ->where('invoice_id', $invoice->id)
                    ->sum('amount');
                $balanceBefore = max(0, (int) $invoice->total_amount - $paidBefore - $invoice->computedCreditedAmount());

                $status = InvoiceStatus::tryFrom((string) $invoice->status);
                if ($status === null || ! $status->isPayable() || $balanceBefore <= 0) {
                    throw BillingException::invoiceNotPayable(
                        (string) $invoice->id,
                        (string) $invoice->status,
                        'La facture '.($invoice->number ?? $invoice->id).' ne peut plus recevoir d’imputation.',
                    );
                }

                if ($allocAmount > $balanceBefore) {
                    throw BillingException::overpayment(
                        'Le montant imputé dépasse le solde restant dû de la facture '.($invoice->number ?? $invoice->id).'.',
                        invoiceId: (string) $invoice->id,
                        requested: $allocAmount,
                        available: $balanceBefore,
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

                $paidSum = $paidBefore + $allocAmount;
                $newStatus = InvoiceStatus::resolveForAmounts(
                    (int) $invoice->total_amount,
                    $paidSum,
                    $invoice->computedCreditedAmount(),
                );
                $invoice->status = $newStatus->value;
                $invoice->save();

                if ($newStatus === InvoiceStatus::Paid || $newStatus === InvoiceStatus::Settled) {
                    $paidEvents[] = new InvoicePaid(
                        organizationId: $organizationId,
                        correlationId: $corrId,
                        invoiceId: (string) $invoice->id,
                        invoiceNumber: (string) ($invoice->number ?? $invoice->id),
                        customerId: (string) $invoice->customer_id,
                        totalAmount: (int) $invoice->total_amount,
                        paidAmount: $paidSum,
                        currency: (string) $payment->currency,
                        paymentId: (string) $payment->id,
                        paidAt: $now->copy()->utc()->toIso8601ZuluString('microsecond'),
                    );
                    if ($invoice->order_id !== null) {
                        OrderSettlementNotifier::notifyIfSettled($organizationId, (string) $invoice->order_id);
                    }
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
