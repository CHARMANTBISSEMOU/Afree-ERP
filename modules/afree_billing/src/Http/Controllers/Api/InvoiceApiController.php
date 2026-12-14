<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Invoice\IssueInvoice;
use Afree\Billing\Domain\Money;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvoiceApiController
{
    public function __construct(private readonly BillingGate $gate) {}

    public function issue(Request $request, string $invoice, IssueInvoice $issueInvoice): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.invoice.issue'), 403);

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
}
