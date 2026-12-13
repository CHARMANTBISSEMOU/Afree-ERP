<?php

declare(strict_types=1);

namespace Afree\Billing\Testing;

use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;

final class InMemoryPaymentQuery implements PaymentQuery
{
    public function __construct(private readonly InMemoryBillingStore $store) {}

    public function findById(string $organizationId, string $paymentId): ?PaymentSummary
    {
        return $this->store->payments[$organizationId.'|'.$paymentId] ?? null;
    }

    public function findByIdempotencyKey(string $organizationId, string $idempotencyKey): ?PaymentSummary
    {
        foreach ($this->store->paymentsForOrganization($organizationId) as $payment) {
            if ($payment->idempotencyKey === $idempotencyKey) {
                return $payment;
            }
        }

        return null;
    }

    /** @return list<PaymentSummary> */
    public function listForInvoice(string $organizationId, string $invoiceId): array
    {
        $matched = [];
        foreach ($this->store->paymentsForOrganization($organizationId) as $payment) {
            foreach ($payment->allocations as $allocation) {
                if ($allocation->invoiceId === $invoiceId) {
                    $matched[] = $payment;
                    break;
                }
            }
        }

        return $matched;
    }

    /** @return list<PaymentSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 50): array
    {
        $matched = array_values(array_filter(
            $this->store->paymentsForOrganization($organizationId),
            static fn (PaymentSummary $payment): bool => $payment->customerId === $customerId,
        ));

        return array_slice($matched, 0, max(1, $limit));
    }

    public function totalPaidForInvoice(string $organizationId, string $invoiceId): int
    {
        $total = 0;
        foreach ($this->store->paymentsForOrganization($organizationId) as $payment) {
            foreach ($payment->allocations as $allocation) {
                if ($allocation->invoiceId === $invoiceId) {
                    $total += $allocation->amount;
                }
            }
        }

        return $total;
    }
}
