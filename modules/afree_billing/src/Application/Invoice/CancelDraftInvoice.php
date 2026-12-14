<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

use Afree\Billing\Contracts\Events\InvoiceCancelled;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CancelDraftInvoice
{
    /** @return array{invoice: BillingInvoice, replayed: bool} */
    public function handle(
        string $organizationId,
        string $invoiceId,
        string $reason,
        ?int $actorUserId = null,
        ?string $correlationId = null,
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw BillingException::invalid('Le motif d’annulation est obligatoire.');
        }
        $corrId = $correlationId !== null && trim($correlationId) !== '' ? trim($correlationId) : (string) Str::uuid7();

        return DB::transaction(function () use ($organizationId, $invoiceId, $reason, $actorUserId, $corrId): array {
            /** @var BillingInvoice|null $invoice */
            $invoice = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->where('id', $invoiceId)
                ->lockForUpdate()
                ->first();

            if ($invoice === null) {
                throw BillingException::invoiceNotFound($invoiceId);
            }

            if ($invoice->statusEnum() === InvoiceStatus::Cancelled) {
                return ['invoice' => $invoice, 'replayed' => true];
            }

            if ($invoice->statusEnum() !== InvoiceStatus::Draft) {
                throw BillingException::invoiceNotIssuable(
                    $invoice->id,
                    (string) $invoice->status,
                    'Une facture émise ne peut pas être annulée ; corrigez-la avec un avoir.',
                );
            }

            $cancelledAt = now();
            $invoice->forceFill([
                'status' => InvoiceStatus::Cancelled->value,
                'cancellation_reason' => $reason,
                'cancelled_at' => $cancelledAt,
                'cancelled_by' => $actorUserId,
            ])->save();

            event(new InvoiceCancelled(
                organizationId: $organizationId,
                correlationId: $corrId,
                invoiceId: $invoice->id,
                invoiceNumber: $invoice->number,
                customerId: $invoice->customer_id,
                orderId: $invoice->order_id,
                reason: $reason,
                cancelledAt: $cancelledAt->toIso8601String(),
            ));

            return ['invoice' => $invoice, 'replayed' => false];
        });
    }
}
