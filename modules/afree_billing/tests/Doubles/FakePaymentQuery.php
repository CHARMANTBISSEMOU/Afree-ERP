<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Doubles;

use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;

/** Implémentation en mémoire de PaymentQuery isolée par organisation (pour tests consommateurs). */
final class FakePaymentQuery implements PaymentQuery
{
    /** @var array<string, PaymentSummary> */
    private array $payments = [];

    public function put(PaymentSummary $payment): void
    {
        $this->payments[$payment->id] = $payment;
    }

    public function findById(string $organizationId, string $paymentId): ?PaymentSummary
    {
        $payment = $this->payments[$paymentId] ?? null;

        return $payment !== null && $payment->organizationId === $organizationId ? $payment : null;
    }

    public function findByIdempotencyKey(string $organizationId, string $idempotencyKey): ?PaymentSummary
    {
        foreach ($this->payments as $payment) {
            if ($payment->organizationId === $organizationId && $payment->idempotencyKey === $idempotencyKey) {
                return $payment;
            }
        }

        return null;
    }

    /** @return list<PaymentSummary> */
    public function listForInvoice(string $organizationId, string $invoiceId): array
    {
        $matches = [];
        foreach ($this->payments as $payment) {
            if ($payment->organizationId !== $organizationId) {
                continue;
            }
            foreach ($payment->allocations as $alloc) {
                if ($alloc->invoiceId === $invoiceId) {
                    $matches[] = $payment;
                    break;
                }
            }
        }

        return $matches;
    }

    /** @return list<PaymentSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 50): array
    {
        $matches = array_values(array_filter(
            $this->payments,
            static fn (PaymentSummary $p): bool => $p->organizationId === $organizationId && $p->customerId === $customerId,
        ));

        return array_slice($matches, 0, max(1, $limit));
    }

    public function totalPaidForInvoice(string $organizationId, string $invoiceId): int
    {
        $total = 0;
        foreach ($this->payments as $payment) {
            if ($payment->organizationId !== $organizationId) {
                continue;
            }
            foreach ($payment->allocations as $alloc) {
                if ($alloc->invoiceId === $invoiceId) {
                    $total += $alloc->amount;
                }
            }
        }

        return $total;
    }
}
