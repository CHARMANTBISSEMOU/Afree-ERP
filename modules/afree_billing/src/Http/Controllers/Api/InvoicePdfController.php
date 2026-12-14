<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Invoice\InvoicePdfRenderer;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class InvoicePdfController
{
    public function __construct(private readonly BillingGate $gate) {}

    public function show(Request $request, string $invoice, InvoicePdfRenderer $renderer): Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.invoice.read'), 403);

        $pdf = $renderer->render($organizationId, $invoice);

        return response($pdf['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf['filename'].'"',
        ]);
    }
}
