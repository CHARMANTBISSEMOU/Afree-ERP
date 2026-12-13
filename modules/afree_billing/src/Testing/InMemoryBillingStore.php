<?php

declare(strict_types=1);

namespace Afree\Billing\Testing;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Dto\ReceivableSummary;

/**
 * Magasin en mémoire partagé par les faux de lecture des contrats Facturation.
 * Utilisable dans les tests unitaires et contractuels des autres modules (ex: Pilotage).
 */
final class InMemoryBillingStore
{
    /** @var array<string, PaymentSummary> indexé par "$orgId|$paymentId" */
    public array $payments = [];

    /** @var array<string, ReceivableSummary> indexé par "$orgId|$invoiceId" */
    public array $receivables = [];

    public function putPayment(PaymentSummary $payment): void
    {
        $this->payments[$payment->organizationId.'|'.$payment->id] = $payment;
    }

    public function putReceivable(ReceivableSummary $receivable): void
    {
        $this->receivables[$receivable->organizationId.'|'.$receivable->invoiceId] = $receivable;
    }

    /** @return list<PaymentSummary> */
    public function paymentsForOrganization(string $organizationId): array
    {
        $items = [];
        foreach ($this->payments as $payment) {
            if ($payment->organizationId === $organizationId) {
                $items[] = $payment;
            }
        }

        usort($items, static fn (PaymentSummary $a, PaymentSummary $b): int => [$b->paymentDate, $b->recordedAt, $b->id] <=> [$a->paymentDate, $a->recordedAt, $a->id]);

        return $items;
    }

    /** @return list<ReceivableSummary> */
    public function receivablesForOrganization(string $organizationId): array
    {
        $items = [];
        foreach ($this->receivables as $receivable) {
            if ($receivable->organizationId === $organizationId) {
                $items[] = $receivable;
            }
        }

        return $items;
    }

    public function reset(): void
    {
        $this->payments = [];
        $this->receivables = [];
    }

    public static function allocation(
        string $allocationId,
        string $paymentId,
        string $invoiceId,
        string $invoiceNumber,
        int $amount,
        string $allocatedAt,
    ): PaymentAllocationSummary {
        return new PaymentAllocationSummary(
            allocationId: $allocationId,
            paymentId: $paymentId,
            invoiceId: $invoiceId,
            invoiceNumber: $invoiceNumber,
            amount: $amount,
            allocatedAt: $allocatedAt,
        );
    }
}
