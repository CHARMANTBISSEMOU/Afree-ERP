<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\CreditNote\IssueCreditNote;
use Afree\Billing\Domain\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CreditNoteApiController
{
    public function store(Request $request, string $invoice, IssueCreditNote $issueCreditNote): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'min:1', 'max:120'],
        ]);
        $key = $request->header('Idempotency-Key') ?: ($data['idempotency_key'] ?? null);
        if (! is_string($key) || trim($key) === '') {
            return response()->json(['error' => [
                'code' => 'billing.credit_note.idempotency_required',
                'message' => 'Fournissez une clé Idempotency-Key.',
            ]], 422);
        }

        $result = $issueCreditNote->handle(
            organizationId: (string) $request->attributes->get('organization_id'),
            invoiceId: $invoice,
            amount: (int) $data['amount'],
            reason: $data['reason'],
            idempotencyKey: $key,
            actorUserId: (int) $request->user()->id,
            correlationId: $request->header('X-Correlation-Id'),
        );
        $creditNote = $result['credit_note'];

        return response()->json(['data' => [
            'id' => $creditNote->id,
            'invoice_id' => $creditNote->invoice_id,
            'number' => $creditNote->number,
            'status' => $creditNote->status,
            'amount' => (int) $creditNote->amount,
            'amount_formatted' => Money::format((int) $creditNote->amount, (string) $creditNote->currency),
            'currency' => $creditNote->currency,
        ], 'replayed' => $result['replayed']], $result['replayed'] ? 200 : 201);
    }
}
