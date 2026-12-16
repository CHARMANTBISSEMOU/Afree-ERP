<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use Afree\Billing\Domain\WalkInCustomer;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Afree\Billing\Infrastructure\Models\BillingPaymentMethod;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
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
        private readonly EloquentPaymentQuery $paymentQuery,
    ) {}

    /**
     * @param  list<array{invoice_id: string, amount: int}>  $allocations
     * @return array{payment: PaymentSummary, replayed: bool, paid_invoice_ids: list<string>}
     */
    public function handle(
        string $organizationId,
        string $customerId,
        string $paymentDate,
        string $methodCode,
        int $amount,
        string $currency,
        ?string $reference,
        string $idempotencyKey,
        ?string $notes = null,
        ?int $actorUserId = null,
        ?string $correlationId = null,
        array $allocations = [],
    ): array {
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120) {
            throw BillingException::invalid('La clé d’idempotence est obligatoire (1 à 120 caractères).');
        }
        if ($amount <= 0) {
            throw BillingException::invalid('Le montant du paiement doit être strictement positif.');
        }

        $normalizedCurrency = Money::normalizeCurrency($currency);
        $methodEnum = PaymentMethodCode::tryFrom(trim($methodCode));
        if ($methodEnum === null) {
            throw BillingException::invalid('Moyen de paiement non reconnu : '.$methodCode);
        }

        $validatedDate = $this->validateDate($paymentDate);
        $cleanRef = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
        $requestedAllocations = $this->normalizeAllocations($allocations, $amount);
        $customer = $this->resolveCustomer($organizationId, $customerId, $amount, $requestedAllocations);
        $corrId = $correlationId !== null && trim($correlationId) !== '' ? trim($correlationId) : (string) Str::uuid7();

        try {
            return DB::transaction(function () use (
                $organizationId,
                $customer,
                $validatedDate,
                $methodEnum,
                $amount,
                $normalizedCurrency,
                $cleanRef,
                $idempotencyKey,
                $notes,
                $actorUserId,
                $corrId,
                $requestedAllocations,
            ): array {
                $existing = BillingPayment::query()
                    ->where('organization_id', $organizationId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->load(['method', 'allocations.invoice']);

                    return [
                        'payment' => $this->paymentQuery->toSummary($existing),
                        'replayed' => true,
                        'paid_invoice_ids' => [],
                    ];
                }

                $methods = self::ensureDefaultMethods($organizationId)->keyBy('code');
                /** @var BillingPaymentMethod|null $methodRow */
                $methodRow = $methods->get($methodEnum->value);
                if ($methodRow === null || ! $methodRow->active) {
                    throw BillingException::invalid('Le moyen de paiement '.$methodEnum->label().' est désactivé.');
                }
                if ($methodRow->requires_reference && $cleanRef === null) {
                    throw BillingException::invalid('Une référence est obligatoire pour le moyen de paiement '.$methodRow->label.'.');
                }

                $allocatedTotal = array_sum($requestedAllocations);
                $unallocatedAmount = $amount - $allocatedTotal;

                $lockedInvoices = $this->lockAndValidateInvoices(
                    $organizationId,
                    $customer['id'],
                    $normalizedCurrency,
                    $requestedAllocations,
                );

                $now = now();
                $payment = new BillingPayment;
                $payment->id = (string) Str::uuid7();
                $payment->organization_id = $organizationId;
                $payment->customer_id = $customer['id'];
                $payment->customer_name = $customer['name'];
                $payment->customer_reference = $customer['reference'];
                $payment->payment_method_id = $methodRow->id;
                $payment->method_code = $methodEnum->value;
                $payment->payment_date = $validatedDate;
                $payment->amount = $amount;
                $payment->allocated_amount = $allocatedTotal;
                $payment->unallocated_amount = $unallocatedAmount;
                $payment->currency = $normalizedCurrency;
                $payment->reference = $cleanRef;
                $payment->idempotency_key = $idempotencyKey;
                $payment->notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
                $payment->recorded_by = $actorUserId;
                $payment->save();

                $allocationSummaries = [];
                $paidEvents = [];
                $paidInvoiceIds = [];

                foreach ($requestedAllocations as $invoiceId => $allocAmount) {
                    $invoice = $lockedInvoices[$invoiceId];

                    $allocation = new BillingPaymentAllocation;
                    $allocation->id = (string) Str::uuid7();
                    $allocation->organization_id = $organizationId;
                    $allocation->payment_id = $payment->id;
                    $allocation->invoice_id = $invoice->id;
                    $allocation->amount = $allocAmount;
                    $allocation->allocated_by = $actorUserId;
                    $allocation->allocated_at = $now;
                    $allocation->save();

                    $allocationSummaries[] = new PaymentAllocationSummary(
                        allocationId: (string) $allocation->id,
                        paymentId: (string) $payment->id,
                        invoiceId: (string) $invoice->id,
                        invoiceNumber: (string) ($invoice->number ?? $invoice->id),
                        amount: $allocAmount,
                        allocatedAt: $now->copy()->utc()->toIso8601ZuluString('microsecond'),
                    );

                    $paidSum = (int) BillingPaymentAllocation::query()
                        ->where('organization_id', $organizationId)
                        ->where('invoice_id', $invoice->id)
                        ->sum('amount');

                    $newStatus = InvoiceStatus::resolveForAmounts(
                        (int) $invoice->total_amount,
                        $paidSum,
                        $invoice->computedCreditedAmount(),
                    );
                    $invoice->status = $newStatus->value;
                    $invoice->save();

                    if ($newStatus === InvoiceStatus::Paid) {
                        $paidInvoiceIds[] = (string) $invoice->id;
                        $paidEvents[] = new InvoicePaid(
                            organizationId: $organizationId,
                            correlationId: $corrId,
                            invoiceId: (string) $invoice->id,
                            invoiceNumber: (string) ($invoice->number ?? $invoice->id),
                            customerId: (string) $invoice->customer_id,
                            totalAmount: (int) $invoice->total_amount,
                            paidAmount: $paidSum,
                            currency: $normalizedCurrency,
                            paymentId: (string) $payment->id,
                            paidAt: $now->copy()->utc()->toIso8601ZuluString('microsecond'),
                        );
                    }
                }

                $payment->load(['method', 'allocations.invoice']);
                $summary = $this->paymentQuery->toSummary($payment);

                event(new PaymentReceived(
                    organizationId: $organizationId,
                    correlationId: $corrId,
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

                return [
                    'payment' => $summary,
                    'replayed' => false,
                    'paid_invoice_ids' => $paidInvoiceIds,
                ];
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->paymentQuery->findByIdempotencyKey($organizationId, $idempotencyKey);
            if ($existing !== null) {
                return [
                    'payment' => $existing,
                    'replayed' => true,
                    'paid_invoice_ids' => [],
                ];
            }

            throw $e;
        }
    }

    /** @return Collection<int, BillingPaymentMethod> */
    public static function ensureDefaultMethods(string $organizationId): Collection
    {
        $defaults = config('billing.default_payment_methods', [
            ['code' => 'cash', 'label' => 'Espèces', 'requires_reference' => false, 'sort_order' => 10],
            ['code' => 'bank_transfer', 'label' => 'Virement bancaire', 'requires_reference' => true, 'sort_order' => 20],
            ['code' => 'check', 'label' => 'Chèque', 'requires_reference' => true, 'sort_order' => 30],
            ['code' => 'mobile_money', 'label' => 'Mobile Money', 'requires_reference' => true, 'sort_order' => 40],
        ]);

        $now = now();
        foreach ($defaults as $method) {
            DB::table('billing_payment_methods')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'code' => (string) $method['code'],
                'label' => (string) $method['label'],
                'active' => true,
                'requires_reference' => (bool) ($method['requires_reference'] ?? false),
                'sort_order' => (int) ($method['sort_order'] ?? 10),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return BillingPaymentMethod::query()
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();
    }

    /**
     * @param  list<array{invoice_id: string, amount: int}>  $allocations
     * @return array<string, int>
     */
    private function normalizeAllocations(array $allocations, int $paymentAmount): array
    {
        $normalized = [];
        $sum = 0;

        foreach ($allocations as $item) {
            $invoiceId = trim((string) ($item['invoice_id'] ?? ''));
            $allocAmount = (int) ($item['amount'] ?? 0);

            if ($invoiceId === '') {
                throw BillingException::invalid('Identifiant de facture manquant dans une imputation.');
            }
            if ($allocAmount <= 0) {
                throw BillingException::invalid('Chaque montant imputé doit être strictement positif.');
            }
            if (isset($normalized[$invoiceId])) {
                throw BillingException::invalid('La facture '.$invoiceId.' apparaît plusieurs fois dans le même paiement.');
            }

            $normalized[$invoiceId] = $allocAmount;
            $sum += $allocAmount;
        }

        if ($sum > $paymentAmount) {
            throw BillingException::overpayment(
                'La somme imputée ('.$sum.') dépasse le montant du paiement ('.$paymentAmount.').',
                requested: $sum,
                available: $paymentAmount,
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
                throw BillingException::invalid('Facture introuvable dans cette organisation : '.$invoiceId);
            }
            if ((string) $invoice->customer_id !== $customerId) {
                throw BillingException::customerMismatch(
                    $customerId,
                    (string) $invoice->customer_id,
                    'La facture '.($invoice->number ?? $invoice->id).' appartient à un autre client.',
                );
            }
            if (strtoupper((string) $invoice->currency) !== $currency) {
                throw BillingException::currencyMismatch(
                    $currency,
                    (string) $invoice->currency,
                    'La devise de la facture '.($invoice->number ?? $invoice->id).' ('.$invoice->currency.') ne correspond pas à '.$currency.'.',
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
                    'La facture '.($invoice->number ?? $invoice->id).' ne peut pas recevoir de paiement (état : '.$invoice->status.').',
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
        }

        return $invoices->all();
    }

    /**
     * @param array<string, int> $requestedAllocations
     * @return array{id: string, name: string, reference: ?string}
     */
    private function resolveCustomer(
        string $organizationId,
        string $customerId,
        int $amount,
        array $requestedAllocations,
    ): array {
        $walkInInvoice = BillingInvoice::query()->where('organization_id', $organizationId)
            ->where('id', $customerId)->where('customer_id', $customerId)->first();
        if ($walkInInvoice?->isWalkIn()) {
            if (count($requestedAllocations) !== 1 || ($requestedAllocations[$customerId] ?? null) !== $amount) {
                throw BillingException::invalid('Un règlement de passage doit être imputé en totalité à sa facture.');
            }

            return ['id' => $customerId, 'name' => WalkInCustomer::NAME, 'reference' => null];
        }

        try {
            $customer = $requestedAllocations !== []
                ? $this->customers->findById($organizationId, $customerId)
                : $this->customers->requireActive($organizationId, $customerId);
            if ($customer === null) {
                throw BillingException::invalid('Client introuvable dans cette organisation.');
            }

            return ['id' => $customer->id, 'name' => $customer->name, 'reference' => $customer->reference];
        } catch (PartnerNotFound) {
            throw BillingException::invalid('Client introuvable dans cette organisation.');
        } catch (PartnerArchived) {
            throw BillingException::invalid('Ce client est archivé : sélectionnez une facture existante à solder ou réactivez sa fiche dans Partenaires.');
        }
    }

    private function validateDate(string $paymentDate): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($paymentDate));
        if ($parsed === false || $parsed->format('Y-m-d') !== trim($paymentDate)) {
            throw BillingException::invalid('Format de date de paiement invalide (attendu AAAA-MM-JJ).');
        }

        return $parsed->format('Y-m-d');
    }
}
