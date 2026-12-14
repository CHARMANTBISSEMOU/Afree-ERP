<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Web;

use Afree\Billing\Application\CreditNote\IssueCreditNote;
use Afree\Billing\Domain\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CreditNoteWebController
{
    public function store(Request $request, string $invoice, IssueCreditNote $issueCreditNote): RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $currency = DB::table('billing_invoices')->where('organization_id', $organizationId)->where('id', $invoice)->value('currency');
        abort_if($currency === null, 404);
        $precision = Money::precision((string) $currency);
        $amountPattern = $precision === 0 ? '/^\\d+$/D' : '/^\\d+(?:[.,]\\d{1,'.$precision.'})?$/D';
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:'.$amountPattern, 'max:20'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:1', 'max:120'],
        ]);

        $issueCreditNote->handle(
            organizationId: $organizationId,
            invoiceId: $invoice,
            amount: Money::parseToMinorUnits($data['amount'], (string) $currency),
            reason: $data['reason'],
            idempotencyKey: $data['idempotency_key'],
            actorUserId: (int) $request->user()->id,
            correlationId: $request->header('X-Correlation-Id'),
        );

        return redirect()->route('billing.invoices.show', $invoice)->with('status', 'L’avoir a été émis.');
    }
}
