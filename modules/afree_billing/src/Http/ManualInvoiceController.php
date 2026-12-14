<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Création manuelle d'une facture en brouillon, sans numéro. */
final class ManualInvoiceController
{
    public function create(Request $request, PartnerSearch $partners, OrganizationProfileQuery $profiles, OrganizationContext $context): View
    {
        $organization = $request->attributes->get('organization_id');

        return view('billing::invoices.create', [
            'customers' => $partners->search($organization, '', 'customer', 100),
            'currency' => $profiles->currencyFor($organization),
            'canReadInvoices' => $context->permits((int) $request->user()->id, $organization, 'billing.invoice.read'),
        ]);
    }

    public function store(Request $request, CustomerQuery $customers, OrganizationProfileQuery $profiles, OrganizationContext $context): RedirectResponse
    {
        $organization = $request->attributes->get('organization_id');

        $data = $request->validate([
            'customer_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'max:3'],
            'lines.*.label' => ['nullable', 'string', 'max:190'],
            'lines.*.quantity' => ['nullable', 'required_with:lines.*.label', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'required_with:lines.*.label', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        // Le client doit exister, être actif et appartenir à cette entreprise.
        try {
            $customer = $customers->requireActive($organization, $data['customer_id']);
        } catch (Throwable) {
            throw ValidationException::withMessages(['customer_id' => 'Client introuvable ou archivé.']);
        }

        $lines = [];
        $subtotal = 0;
        $tax = 0;
        foreach ($data['lines'] as $line) {
            if (empty($line['label'])) {
                continue;
            }
            $amount = (int) round((float) $line['quantity'] * (int) $line['unit_price']);
            $lineTax = (int) round($amount * (float) ($line['tax_rate'] ?? 0) / 100);
            $subtotal += $amount;
            $tax += $lineTax;
            $lines[] = [
                'id' => (string) Str::uuid(),
                'organization_id' => $organization,
                'position' => count($lines) + 1,
                'label' => $line['label'],
                'quantity' => $line['quantity'],
                'unit_price' => (int) $line['unit_price'],
                'tax_rate' => $line['tax_rate'] ?? 0,
                'tax_amount' => $lineTax,
                'total_amount' => $amount + $lineTax,
            ];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins un article.']);
        }

        $id = (string) Str::uuid();
        $address = $customer->billingAddress;
        $currency = $profiles->currencyFor($organization);

        DB::transaction(function () use ($request, $organization, $customer, $address, $lines, $subtotal, $tax, $id, $currency): void {
            DB::table('billing_invoices')->insert([
                'id' => $id,
                'organization_id' => $organization,
                'customer_id' => $customer->id,
                'source' => 'manual',
                'status' => 'draft',
                'customer_name' => $customer->name,
                'customer_tax_id' => $customer->taxId,
                'customer_address' => $address ? trim($address->line1.', '.$address->city) : null,
                'currency' => $currency,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $subtotal + $tax,
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($lines as $line) {
                DB::table('billing_invoice_lines')->insert($line + [
                    'invoice_id' => $id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $response = $context->permits((int) $request->user()->id, $organization, 'billing.invoice.read')
            ? redirect()->route('billing.invoices.show', $id)
            : redirect()->route('billing.invoices.create');

        return $response->with('billing_draft_saved', true);
    }
}