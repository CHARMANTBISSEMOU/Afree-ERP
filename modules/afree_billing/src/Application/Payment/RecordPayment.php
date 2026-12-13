<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Billing\Contracts\Exceptions\CurrencyMismatchException;
use Afree\Billing\Contracts\Exceptions\CustomerMismatchException;
use Afree\Billing\Contracts\Exceptions\InvalidPaymentException;
use Afree\Billing\Contracts\Exceptions\InvoiceNotPayableException;
use Afree\Billing\Contracts\Exceptions\OverpaymentException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Afree\Billing\Infrastructure\Models\BillingPaymentMethod;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enregistre un paiement client manuel, impute tout ou partie sur des factures éligibles,
 * bloque les dépassements et garantit l'idempotence (anti-doublon) par clé de réessai.
 */
final class RecordPayment
{
    public function __construct(
        private readonly CustomerQuery $customers,
        private readonly EnsureDefaultPaymentMethods $ensureMethods,
        private readonly EloquentPaymentQuery $paymentQuery,
    ) {}

    public function handle(RecordPaymentInput $input): RecordPaymentResult
    {
        $idempotencyKey = trim($input->idempotencyKey);
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120) {
            throw new InvalidPaymentException('La clé d’idempotence est obligatoire (1 à 120 caractères).');
        }

        if ($input->amount <= 0) {
            throw new InvalidPaymentException('Le montant du paiement doit être strictement positif.');
        }

        $currency = Money::normalizeCurrency($input->currency);
        $methodCode = PaymentMethodCode::tryFrom(trim($input->methodCode));
        if ($methodCode === null) {
            throw new InvalidPaymentException('Moyen de paiement non reconnu : '.$input->methodCode);
        }

        $paymentDate = $this->validateDate($input->paymentDate);
        $reference = $input->reference !== null ? trim($input->reference) : null;
        if ($reference === '') {
            $reference = null;
        }

        $requestedAllocations = $this->normalizeAllocations($input->allocations, $input->amount);

        $customer = $this->resolveCustomer($input->organizationId, $input->customerId, $requestedAllocations !== []);
        $correlationId = ($input->correlationId !== null && trim($input->correlationId) !== '')
            ? trim($input->correlationId)
            : (string) Str::uuid7();

        try {
            return DB::transaction(function () use (
                $input,
                $idempotencyKey,
                $currency,
                $methodCode,
                $paymentDate,
                $reference,
                $requestedAllocations,
                $customer,
                $correlationId,
            ): RecordPaymentResult {
                $existing = BillingPayment::query()
                    ->where('organization_id', $input->organizationId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->load(['method', 'allocations.invoice']);

                    return new RecordPaymentResult(
                        payment: $this->paymentQuery->toSummary($existing),
                        replayed: true,
                        paidInvoiceIds: [],
                    );
                }

                $methods = $this->ensureMethods->handle($input->organizationId)->keyBy('code');
                /** @var BillingPaymentMethod|null $methodRow */
                $methodRow = $methods->get($methodCode->value);
                if ($methodRow === null || ! $methodRow->active) {
                    throw new InvalidPaymentException('Le moyen de paiement '.$methodCode->label().' est désactivé.');
                }
                if ($methodRow->requires_reference && $reference === null) {
                    throw new InvalidPaymentException('Une référence est obligatoire pour le moyen de paiement '.$methodRow->label.'.');
                }

                $allocatedTotal = 0;
                foreach ($requestedAllocations as $amount) {
                    $allocatedTotal += $amount;
                }
                $unallocatedAmount = $input->amount - $allocatedTotal;

                $lockedInvoices = $this->lockAndValidateInvoices(
                    $input->organizationId,
                    $input->customerId,
                    $currency,
                    $requestedAllocations,
                );

                $now = now();
                $payment = new BillingPayment;
                $payment->id = (string) Str::uuid7();
                $payment->organization_id = $input->organizationId;
                $payment->customer_id = $customer->id;
                $payment->customer_name = $customer->name;
                $payment->customer_reference = $customer->reference;
                $payment->payment_method_id = $methodRow->id;
                $payment->method_code = $methodCode->value;
                $payment->payment_date = $paymentDate;
                $payment->amount = $input->amount;
                $payment->allocated_amount = $allocatedTotal;
                $payment->unallocated_amount = $unallocatedAmount;
                $payment->currency = $currency;
                $payment->reference = $reference;
                $payment->idempotency_key = $idempotencyKey;
                $payment->notes = $input->notes !== null && trim($input->notes) !== '' ? trim($input->notes) : null;
                $payment->recorded_by = $input->actorUserId;
                $payment->save();

                $allocationSummaries = [];
                $paidEvents = [];
                $paidInvoiceIds = [];

                foreach ($requestedAllocations as $invoiceId => $allocAmount) {
                    $invoice = $lockedInvoices[$invoiceId];

                    $allocation = new BillingPaymentAllocation;
                    $allocation->id = (string) Str::uuid7();
                    $allocation->organization_id = $input->organizationId;
                    $allocation->payment_id = $payment->id;
                    $allocation->invoice_id = $invoice->id;
                    $allocation->amount = $allocAmount;
                    $allocation->allocated_by = $input->actorUserId;
                    $allocation->allocated_at = $now;
                    $allocation->save();

                    $allocationSummaries[] = new PaymentAllocationSummary(
                        allocationId: (string) $allocation->id,
                        paymentId: (string) $payment->id,
                        invoiceId: (string) $invoice->id,
                        invoiceNumber: (string) ($invoice->invoice_number ?? $invoice->id),
                        amount: $allocAmount,
                        allocatedAt: $now->copy()->utc()->toIso8601ZuluString('microsecond'),
                    );

                    $paidSum = (int) BillingPaymentAllocation::query()
                        ->where('organization_id', $input->organizationId)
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
                        $paidInvoiceIds[] = (string) $invoice->id;
                        $paidEvents[] = new InvoicePaid(
                            organizationId: $input->organizationId,
                            correlationId: $correlationId,
                            invoiceId: (string) $invoice->id,
                            invoiceNumber: (string) ($invoice->invoice_number ?? $invoice->id),
                            customerId: (string) $invoice->customer_id,
                            totalAmount: (int) $invoice->total_amount,
                            paidAmount: $paidSum,
                            currency: $currency,
                            paymentId: (string) $payment->id,
                            paidAt: ($invoice->paid_at ?? $now)->copy()->utc()->toIso8601ZuluString('microsecond'),
                        );
                    }
                }

                $payment->load(['method', 'allocations.invoice']);
                $summary = $this->paymentQuery->toSummary($payment);

                event(new PaymentReceived(
                    organizationId: $input->organizationId,
                    correlationId: $correlationId,
                    paymentId: $summary->id,
                    customerId: $summary->customerId,
                    amount: $summary->amount,
                    allocatedAmount: $summary->allocatedAmount,
                    unallocatedAmount: $summary->unallocatedAmount,
                    currency: $summary->currency,
                    methodCode: $summary->methodCode,
                    paymentDate: $summary->paymentDate,
                    reference: $summary->reference,
                    idempotencyKey: $summary->idempotencyKey,
                    allocations: $allocationSummaries,
                ));

                foreach ($paidEvents as $paidEvent) {
                    event($paidEvent);
                }

                return new RecordPaymentResult(
                    payment: $summary,
                    replayed: false,
                    paidInvoiceIds: $paidInvoiceIds,
                );
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->paymentQuery->findByIdempotencyKey($input->organizationId, $idempotencyKey);
            if ($existing !== null) {
                return new RecordPaymentResult(
                    payment: $existing,
                    replayed: true,
                    paidInvoiceIds: [],
                );
            }

            throw $e;
        }
    }

    /**
     * @param  list<array{invoice_id: string, amount: int}>  $allocations
     * @return array<string, int> invoice_id => amount
     */
    private function normalizeAllocations(array $allocations, int $paymentAmount): array
    {
        $normalized = [];
        $sum = 0;

        foreach ($allocations as $item) {
            $invoiceId = trim((string) ($item['invoice_id'] ?? ''));
            $amount = (int) ($item['amount'] ?? 0);

            if ($invoiceId === '') {
                throw new InvalidPaymentException('Identifiant de facture manquant dans une imputation.');
            }
            if ($amount <= 0) {
                throw new InvalidPaymentException('Chaque montant imputé doit être strictement positif.');
            }
            if (isset($normalized[$invoiceId])) {
                throw new InvalidPaymentException('La facture '.$invoiceId.' apparaît plusieurs fois dans le même paiement.');
            }

            $normalized[$invoiceId] = $amount;
            $sum += $amount;
        }

        if ($sum > $paymentAmount) {
            throw new OverpaymentException(
                'La somme imputée ('.$sum.') dépasse le montant du paiement ('.$paymentAmount.').',
                requestedAmount: $sum,
                availableAmount: $paymentAmount,
            );
        }

        return $normalized;
    }

    /**
     * @param  array<string, int>  $requestedAllocations
     * @return array<string, BillingInvoice>
     */
    private function lockAndValidateInvoices(
        string $organizationId,
        string $customerId,
        string $currency,
        array $requestedAllocations,
    ): array {
        if ($requestedAllocations === []) {
            return [];
        }

        $invoiceIds = array_keys($requestedAllocations);
        sort($invoiceIds);

        $invoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $invoiceIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($requestedAllocations as $invoiceId => $allocAmount) {
            /** @var BillingInvoice|null $invoice */
            $invoice = $invoices->get($invoiceId);
            if ($invoice === null) {
                throw new InvalidPaymentException('Facture introuvable dans cette organisation : '.$invoiceId);
            }
            if ((string) $invoice->customer_id !== $customerId) {
                throw new CustomerMismatchException(
                    $customerId,
                    (string) $invoice->customer_id,
                    'La facture '.($invoice->invoice_number ?? $invoice->id).' appartient à un autre client.',
                );
            }
            if (strtoupper((string) $invoice->currency) !== $currency) {
                throw new CurrencyMismatchException(
                    $currency,
                    (string) $invoice->currency,
                    'La devise de la facture '.($invoice->invoice_number ?? $invoice->id).' ('.$invoice->currency.') ne correspond pas à '.$currency.'.',
                );
            }

            $status = InvoiceStatus::tryFrom((string) $invoice->status);
            if ($status === null || ! $status->isPayable() || (int) $invoice->balance_amount <= 0) {
                throw new InvoiceNotPayableException(
                    (string) $invoice->id,
                    (string) $invoice->status,
                    'La facture '.($invoice->invoice_number ?? $invoice->id).' ne peut pas recevoir de paiement (état : '.$invoice->status.').',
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
        }

        return $invoices->all();
    }

    private function resolveCustomer(
        string $organizationId,
        string $customerId,
        bool $settlingExistingInvoice,
    ): CustomerSummary {
        try {
            if ($settlingExistingInvoice) {
                $customer = $this->customers->findById($organizationId, $customerId);
                if ($customer === null) {
                    throw new InvalidPaymentException('Client introuvable dans cette organisation.');
                }

                return $customer;
            }

            return $this->customers->requireActive($organizationId, $customerId);
        } catch (PartnerNotFound) {
            throw new InvalidPaymentException('Client introuvable dans cette organisation.');
        } catch (PartnerArchived) {
            throw new InvalidPaymentException('Ce client est archivé : sélectionnez une facture existante à solder ou réactivez sa fiche dans Partenaires.');
        }
    }

    private function validateDate(string $paymentDate): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($paymentDate));
        if ($parsed === false || $parsed->format('Y-m-d') !== trim($paymentDate)) {
            throw new InvalidPaymentException('Format de date de paiement invalide (attendu AAAA-MM-JJ).');
        }

        return $parsed->format('Y-m-d');
    }
}
