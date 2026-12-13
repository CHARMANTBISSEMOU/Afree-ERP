<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

use Afree\Billing\Contracts\Dto\PaymentSummary;

/**
 * Contrat public de lecture des paiements clients.
 * Chaque appel est strictement isolé à une organisation.
 */
interface PaymentQuery
{
    public function findById(string $organizationId, string $paymentId): ?PaymentSummary;

    public function findByIdempotencyKey(string $organizationId, string $idempotencyKey): ?PaymentSummary;

    /** @return list<PaymentSummary> */
    public function listForInvoice(string $organizationId, string $invoiceId): array;

    /** @return list<PaymentSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 50): array;

    public function totalPaidForInvoice(string $organizationId, string $invoiceId): int;
}
