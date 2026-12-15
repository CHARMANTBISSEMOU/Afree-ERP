<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Application\Invoice\CancelDraftInvoice;
use Afree\Billing\Application\Invoice\IssueInvoice;
use Afree\Billing\Application\Invoice\InvoicePdfRenderer;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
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

    public function show(Request $request, string $invoice): View|JsonResponse
    {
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

        return view('billing::invoices.show', [
            'invoice' => $row,
            'lines' => $lines,
            'statuses' => self::STATUSES,
        ]);
    }

    public function pdf(Request $request, string $invoice, InvoicePdfRenderer $renderer): \Illuminate\Http\Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $row = DB::table('billing_invoices')
            ->where('organization_id', $organizationId)
            ->where('id', $invoice)
            ->first();
        abort_if($row === null || in_array($row->status, ['draft', 'cancelled'], true), 404);

        $profileContract = 'Afree\\Organisation\\Contracts\\Services\\OrganizationProfileQuery';
        abort_unless(app()->bound($profileContract), 503, 'Le profil officiel de l’entreprise est indisponible.');
        $issuer = app($profileContract)->findByOrganization($organizationId);
        abort_if($issuer === null, 409, 'Complétez la fiche Organisation avant de télécharger la facture.');

        $lines = DB::table('billing_invoice_lines')
            ->where('invoice_id', $row->id)
            ->orderBy('position')
            ->get();
        $pdfLines = [
            $issuer->legalName,
            $issuer->address ?? trim(implode(', ', array_filter([$issuer->city, $issuer->country]))),
            'Identifiant fiscal : '.($issuer->taxId ?? '—'),
            'Courriel : '.($issuer->email ?? '—').'    Téléphone : '.($issuer->phone ?? '—'),
            '',
            'FACTURE '.$row->number,
            'Date : '.($row->issue_date ?? '—').'    Échéance : '.($row->due_date ?? '—'),
            'Client : '.($row->customer_name ?? '—'),
            'Identifiant fiscal client : '.($row->customer_tax_id ?? '—'),
            'Adresse client : '.($row->customer_address ?? '—'),
            'Commande : '.($row->order_id ?? 'Facture manuelle'),
            '',
            'LIGNES',
        ];
        foreach ($lines as $line) {
            $pdfLines[] = sprintf(
                '%s | %s x %s | taxe %s%% | %s',
                (string) $line->label,
                (string) $line->quantity,
                Money::format((int) $line->unit_price, (string) $row->currency),
                rtrim(rtrim((string) $line->tax_rate, '0'), '.'),
                Money::format((int) $line->total_amount, (string) $row->currency),
            );
        }
        $pdfLines[] = '';
        $pdfLines[] = 'Total hors taxes : '.Money::format((int) $row->subtotal_amount, (string) $row->currency);
        $pdfLines[] = 'Taxes : '.Money::format((int) $row->tax_amount, (string) $row->currency);
        $pdfLines[] = 'Total TTC : '.Money::format((int) $row->total_amount, (string) $row->currency);

        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($row->number ?? $row->id)).'.pdf';

        return response($renderer->render($pdfLines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function issue(Request $request, string $invoice, IssueInvoice $issueInvoice): \Illuminate\Http\RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        try {
            $issueInvoice->handle(
                organizationId: $organizationId,
                invoiceId: $invoice,
                actorUserId: (int) $request->user()->id,
                correlationId: $request->header('X-Correlation-Id'),
            );
        } catch (BillingException $exception) {
            // Facture inconnue ou d'une autre entreprise : même réponse, sans rien révéler.
            abort_if($exception->errorCode() === BillingException::CODE_INVOICE_NOT_FOUND, 404);

            return redirect()->route('billing.invoices.show', $invoice)->withErrors(['invoice' => $exception->getMessage()]);
        }

        return redirect()->route('billing.invoices.show', $invoice)->with('status', 'La facture a été émise.');
    }

    public function cancel(Request $request, string $invoice, CancelDraftInvoice $cancelInvoice): \Illuminate\Http\RedirectResponse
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
