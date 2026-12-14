<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Invoice\IssueInvoice;
use Afree\Billing\Application\Invoice\CancelDraftInvoice;
use Afree\Billing\Domain\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvoiceApiController
{
    public function issue(Request $request, string $invoice, IssueInvoice $issueInvoice): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;

        $result = $issueInvoice->handle(
            organizationId: $organizationId,
            invoiceId: $invoice,
            actorUserId: $userId,
            correlationId: $request->header('X-Correlation-Id'),
        );
        $i = $result['invoice'];

        return response()->json([
            'data' => [
                'id' => $i->id,
                'number' => $i->number,
                'status' => $i->status,
                'issue_date' => $i->issue_date?->toDateString(),
                'due_date' => $i->due_date?->toDateString(),
                'currency' => $i->currency,
                'total_amount' => (int) $i->total_amount,
                'total_formatted' => Money::format((int) $i->total_amount, $i->currency),
            ],
            'replayed' => $result['replayed'],
        ], $result['replayed'] ? 200 : 201);
    }

    public function cancel(Request $request, string $invoice, CancelDraftInvoice $cancelInvoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $organizationId = (string) $request->attributes->get('organization_id');
        $result = $cancelInvoice->handle(
            organizationId: $organizationId,
            invoiceId: $invoice,
            reason: $data['reason'],
            actorUserId: (int) $request->user()->id,
            correlationId: $request->header('X-Correlation-Id'),
        );

        return response()->json([
            'data' => ['id' => $result['invoice']->id, 'status' => $result['invoice']->status],
            'replayed' => $result['replayed'],
        ], $result['replayed'] ? 200 : 201);
    }
}
