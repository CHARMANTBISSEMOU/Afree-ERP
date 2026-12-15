<?php

declare(strict_types=1);

namespace Afree\Billing\Application\CreditNote;

use Afree\Billing\Contracts\Events\CreditNoteIssued;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Infrastructure\Models\BillingCreditNote;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IssueCreditNote
{
    /** @return array{credit_note: BillingCreditNote, replayed: bool} */
    public function handle(
        string $organizationId,
        string $invoiceId,
        int $amount,
        string $reason,
        string $idempotencyKey,
        ?int $actorUserId = null,
        ?string $correlationId = null,
    ): array {
        $reason = trim($reason);
        $idempotencyKey = trim($idempotencyKey);
        if ($amount <= 0) {
            throw BillingException::invalid('Le montant de l’avoir doit être strictement positif.');
        }
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 1000) {
            throw BillingException::invalid('Le motif de l’avoir doit contenir de 3 à 1000 caractères.');
        }
        if ($idempotencyKey === '' || mb_strlen($idempotencyKey) > 120) {
            throw BillingException::invalid('La clé d’idempotence est obligatoire (1 à 120 caractères).');
        }
        $correlationId = trim((string) $correlationId) ?: (string) Str::uuid7();

        return DB::transaction(function () use ($organizationId, $invoiceId, $amount, $reason, $idempotencyKey, $actorUserId, $correlationId): array {
            $existing = BillingCreditNote::query()
                ->where('organization_id', $organizationId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if ((string) $existing->invoice_id !== $invoiceId || (int) $existing->amount !== $amount || (string) $existing->reason !== $reason) {
                    throw BillingException::invalid('Cette clé d’idempotence a déjà été utilisée pour un autre avoir.');
                }

                return ['credit_note' => $existing, 'replayed' => true];
            }

            /** @var BillingInvoice|null $invoice */
            $invoice = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->whereKey($invoiceId)
                ->lockForUpdate()
                ->first();
            if ($invoice === null) {
                throw BillingException::invoiceNotFound($invoiceId);
            }
            if (in_array($invoice->status, ['draft', 'cancelled'], true)) {
                throw BillingException::invoiceNotIssuable($invoiceId, (string) $invoice->status, 'Un avoir ne peut être émis que pour une facture émise.');
            }
            $credited = (int) BillingCreditNote::query()
                ->where('organization_id', $organizationId)
                ->where('invoice_id', $invoiceId)
                ->where('status', 'issued')
                ->sum('amount');
            $remaining = max(0, (int) $invoice->total_amount - $credited);
            if ($amount > $remaining) {
                throw BillingException::overpayment(
                    'Le montant de l’avoir dépasse le montant encore corrigible de la facture.',
                    invoiceId: $invoiceId,
                    requested: $amount,
                    available: $remaining,
                );
            }

            $year = now()->year;
            $number = $this->nextNumber($organizationId, $year);
            $creditNote = BillingCreditNote::query()->create([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'invoice_id' => $invoiceId,
                'number' => $number,
                'status' => 'issued',
                'reason' => $reason,
                'currency' => Money::normalizeCurrency((string) $invoice->currency),
                'amount' => $amount,
                'idempotency_key' => $idempotencyKey,
                'issued_at' => now(),
                'issued_by' => $actorUserId,
            ]);

            $paid = $invoice->computedPaidAmount();
            $credited += $amount;
            $invoice->status = InvoiceStatus::resolveForAmounts((int) $invoice->total_amount, $paid, $credited)->value;
            $invoice->save();

            event(new CreditNoteIssued(
                organizationId: $organizationId,
                correlationId: $correlationId,
                creditNoteId: (string) $creditNote->id,
                creditNoteNumber: $number,
                invoiceId: $invoiceId,
                amount: $amount,
                currency: (string) $invoice->currency,
            ));

            return ['credit_note' => $creditNote, 'replayed' => false];
        });
    }

    private function nextNumber(string $organizationId, int $year): string
    {
        DB::table('billing_credit_note_sequences')->insertOrIgnore([
            'organization_id' => $organizationId,
            'year' => $year,
            'next_number' => 1,
        ]);
        $sequence = DB::table('billing_credit_note_sequences')
            ->where('organization_id', $organizationId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();
        $number = (int) $sequence->next_number;
        DB::table('billing_credit_note_sequences')
            ->where('organization_id', $organizationId)
            ->where('year', $year)
            ->update(['next_number' => $number + 1]);

        return sprintf('AV-%d-%06d', $year, $number);
    }
}
