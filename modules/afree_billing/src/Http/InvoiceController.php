<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Application\Invoice\CancelDraftInvoice;
use Afree\Base\Documents\MonochromePdf;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Billing\Application\Invoice\IssueInvoice;
use Afree\Billing\Domain\Money;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

final class InvoiceController
{
    private const STATUSES = [
        'draft' => 'Brouillon',
        'issued' => 'Émise',
        'partially_paid' => 'Partiellement payée',
        'partially_credited' => 'Partiellement compensée par un avoir',
        'settled' => 'Réglée par paiement et avoir',
        'credited' => 'Entièrement compensée par un avoir',
        'paid' => 'Payée',
        'cancelled' => 'Annulée',
    ];

    public function index(Request $request, OrganizationContext $context): View|JsonResponse
    {
        $organization = $request->attributes->get('organization_id');
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        $invoices = DB::table('billing_invoices')
            ->where('organization_id', $organization)
            ->when($search !== '', fn ($query) => $query->where(fn ($group) => $group
                ->whereLike('number', "%{$search}%")
                ->orWhereLike('customer_name', "%{$search}%")))
            ->when(isset(self::STATUSES[$status]), fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['data' => $invoices->items(), 'meta' => [
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
                'per_page' => $invoices->perPage(),
                'total' => $invoices->total(),
            ]]);
        }

        return view('billing::invoices.index', [
            'invoices' => $invoices,
            'statuses' => self::STATUSES,
            'search' => $search,
            'status' => $status,
            'canCreateInvoice' => $context->permits((int) $request->user()->id, (string) $organization, 'billing.invoice.create'),
        ]);
    }

    public function show(
        Request $request,
        string $invoice,
        OrganizationContext $context,
        ModuleLifecycle $modules,
    ): View|JsonResponse {
        $organization = $request->attributes->get('organization_id');

        // Le filtre sur l'entreprise empêche de lire la facture d'une autre.
        $row = DB::table('billing_invoices')
            ->where('organization_id', $organization)
            ->where('id', $invoice)
            ->first();
        abort_if($row === null, 404);

        $lines = DB::table('billing_invoice_lines')
            ->where('invoice_id', $row->id)
            ->orderBy('position')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['data' => [
                'id' => $row->id,
                'organization_id' => $row->organization_id,
                'customer_id' => $row->customer_id,
                'order_id' => $row->order_id,
                'source' => $row->source,
                'number' => $row->number,
                'status' => $row->status,
                'currency' => $row->currency,
                'issue_date' => $row->issue_date,
                'due_date' => $row->due_date,
                'subtotal_amount' => (int) $row->subtotal_amount,
                'tax_amount' => (int) $row->tax_amount,
                'total_amount' => (int) $row->total_amount,
                'lines' => $lines,
            ]]);
        }

        $organization = (string) $organization;
        $userId = (int) $request->user()->id;
        $salesOrder = null;
        if ($row->order_id !== null
            && Route::has('sales.orders.show')
            && $context->permits($userId, $organization, ModuleLifecycle::permission('afree_sales'))
            && $context->permits($userId, $organization, 'sales.order.read')
            && ($modules->entries($organization)['afree_sales']['state'] ?? null) === 'active'
            && app()->bound(OrderQuery::class)
        ) {
            try {
                $salesOrder = app(OrderQuery::class)->find($organization, (string) $row->order_id);
            } catch (SalesException $exception) {
                if ($exception->errorCode !== 'sales.not_found') {
                    throw $exception;
                }
            }
        }

        $awaitingPayment = in_array($row->status, ['issued', 'partially_paid', 'partially_credited'], true);
        $balance = $awaitingPayment
            ? BillingInvoice::query()->where('organization_id', $organization)->find($row->id)?->computedBalanceAmount()
            : null;
        $canRecordPayment = $balance > 0
            && Route::has('billing.payments.create')
            && $context->permits($userId, $organization, ModuleLifecycle::permission('afree_billing'))
            && $context->permits($userId, $organization, 'billing.payment.read')
            && $context->permits($userId, $organization, 'billing.payment.create');
        $canIssueInvoice = $row->status === 'draft'
            && $context->permits($userId, $organization, 'billing.invoice.issue');
        $canCancelDraft = $row->status === 'draft'
            && $context->permits($userId, $organization, 'billing.invoice.cancel');
        $canIssueCredit = !in_array($row->status, ['draft', 'cancelled', 'credited'], true)
            && $context->permits($userId, $organization, 'billing.creditnote.create');

        return view('billing::invoices.show', [
            'invoice' => $row,
            'salesOrder' => $salesOrder,
            'canIssueInvoice' => $canIssueInvoice,
            'canCancelDraft' => $canCancelDraft,
            'canIssueCredit' => $canIssueCredit,
            'canRecordPayment' => $canRecordPayment,
            'balanceLabel' => $balance === null ? null : Money::format($balance, $row->currency),
            'lines' => $lines,
            'statuses' => self::STATUSES,
        ]);
    }

    public function pdf(Request $request, string $invoice, MonochromePdf $renderer): Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $row = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('id', $invoice)
            ->first();
        abort_if($row === null || in_array($row->status, ['draft', 'cancelled'], true), 404);

        $lines = DB::table('billing_invoice_lines')
            ->where('invoice_id', $row->id)
            ->orderBy('position')
            ->get();
        $issuer = $row->issuer_snapshot;
        $issuerLines = $issuer === null
            ? ['Identité de l’émetteur non enregistrée à l’émission.']
            : [
                $issuer['legal_name'],
                $issuer['address'] ?? '—',
                'Identifiant fiscal : '.($issuer['tax_id'] ?? '—'),
                'Courriel : '.($issuer['email'] ?? '—').'    Téléphone : '.($issuer['phone'] ?? '—'),
            ];
        $pdfLines = [
            'FACTURE '.$row->number,
            ...$issuerLines,
            '',
            'Date : '.($row->issue_date?->toDateString() ?? '—').'    Échéance : '.($row->due_date?->toDateString() ?? '—'),
            'Client : '.($row->customer_name ?? '—'),
            'Identifiant fiscal client : '.($row->customer_tax_id ?? '—'),
            'Adresse client : '.($row->customer_address ?? '—'),
            'Commande : '.($row->order_id ?? 'Facture manuelle'),
        ];
        $table = [
            'headers' => ['Article', 'Quantité', 'Prix unitaire HT', 'Taxe', 'Total TTC'],
            'rows' => [],
            'widths' => [2.1, 0.8, 1, 0.7, 1],
        ];
        foreach ($lines as $line) {
            $table['rows'][] = [
                (string) $line->label,
                (string) $line->quantity,
                Money::format((int) $line->unit_price, (string) $row->currency),
                (str_contains((string) $line->tax_rate, '.')
                    ? rtrim(rtrim((string) $line->tax_rate, '0'), '.')
                    : (string) $line->tax_rate).' %',
                Money::format((int) $line->total_amount, (string) $row->currency),
            ];
        }
        $footer = [
            'Total hors taxes : '.Money::format((int) $row->subtotal_amount, (string) $row->currency),
            'Taxes : '.Money::format((int) $row->tax_amount, (string) $row->currency),
            'Total TTC : '.Money::format((int) $row->total_amount, (string) $row->currency),
        ];
        // The logo is the current organization's export branding. Legal identity
        // above always comes from the immutable issue-time snapshot.
        $logo = app()->bound(OrganizationProfileQuery::class)
            ? app(OrganizationProfileQuery::class)->logoFor($organizationId)
            : null;

        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($row->number ?? $row->id)).'.pdf';

        return response($renderer->render($pdfLines, $logo?->bytes, $logo?->mimeType, $table, $footer), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function issue(Request $request, string $invoice, IssueInvoice $issueInvoice): RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $issueInvoice->handle(
            organizationId: $organizationId,
            invoiceId: $invoice,
            actorUserId: (int) $request->user()->id,
            correlationId: $request->header('X-Correlation-Id'),
        );

        return redirect()->route('billing.invoices.show', $invoice)->with('status', 'La facture a été émise.');
    }

    public function cancel(Request $request, string $invoice, CancelDraftInvoice $cancelInvoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $cancelInvoice->handle(
            organizationId: (string) $request->attributes->get('organization_id'),
            invoiceId: $invoice,
            reason: $data['reason'],
            actorUserId: (int) $request->user()->id,
            correlationId: $request->header('X-Correlation-Id'),
        );

        return redirect()->route('billing.invoices.show', $invoice)->with('status', 'Le brouillon a été annulé.');
    }
}
