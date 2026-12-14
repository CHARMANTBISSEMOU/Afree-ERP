<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class InvoiceController
{
    private const STATUSES = [
        'draft' => 'Brouillon',
        'issued' => 'Émise',
        'partially_paid' => 'Partiellement payée',
        'paid' => 'Payée',
        'cancelled' => 'Annulée',
    ];

    public function index(Request $request, OrganizationContext $context): View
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

        return view('billing::invoices.index', [
            'invoices' => $invoices,
            'statuses' => self::STATUSES,
            'search' => $search,
            'status' => $status,
            'canCreateInvoice' => $context->permits((int) $request->user()->id, $organization, 'billing.invoice.create'),
        ]);
    }

    public function show(Request $request, string $invoice): View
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

        return view('billing::invoices.show', [
            'invoice' => $row,
            'lines' => $lines,
            'statuses' => self::STATUSES,
        ]);
    }
}