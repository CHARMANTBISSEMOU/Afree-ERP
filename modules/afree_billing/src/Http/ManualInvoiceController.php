<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Contracts\Events\InvoiceGenerated;
use Afree\Billing\Domain\Money;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Http\JsonResponse;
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
    public function create(Request $request, PartnerSearch $partners, OrganizationContext $context): View
    {
        $organization = $request->attributes->get('organization_id');

        return view('billing::invoices.create', [
            'customers' => $partners->search($organization, '', 'customer', 100),
            'currency' => $this->currencyFor((string) $organization),
            'canReadInvoices' => $context->permits((int) $request->user()->id, (string) $organization, 'billing.invoice.read'),
        ]);
    }

    public function store(Request $request, CustomerQuery $customers, OrganizationContext $context): RedirectResponse|JsonResponse
    {
        $organization = $request->attributes->get('organization_id');
        $currency = $this->currencyFor((string) $organization);

        $data = $request->validate([
            'customer_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'max:3'],
            'lines.*.label' => ['nullable', 'string', 'max:190'],
            'lines.*.quantity' => ['nullable', 'required_with:lines.*.label', 'regex:/^\d+(?:\.\d{1,3})?$/D', 'gt:0', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'required_with:lines.*.label', 'numeric', 'regex:/^\d+(?:[.,]\d{1,2})?$/D', 'min:0', 'max:1000000000'],
            'lines.*.tax_rate' => ['nullable', 'regex:/^(?:\d{1,2}|100)(?:\.\d{1,3})?$/D', 'min:0', 'max:100'],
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
            $quantity = $this->scaledDecimal((string) $line['quantity'], 3);
            try {
                $unitPrice = Money::parseToMinorUnits((string) $line['unit_price'], $currency);
            } catch (\Afree\Billing\Contracts\Exceptions\BillingException $exception) {
                throw ValidationException::withMessages(['lines' => $exception->getMessage()]);
            }
            $amount = $this->roundDivide($unitPrice * $quantity, 1000);
            $taxRate = $this->scaledDecimal((string) ($line['tax_rate'] ?? '0'), 3);
            $lineTax = $this->multiplyPercent($amount, $taxRate);
            $subtotal += $amount;
            $tax += $lineTax;
            $lines[] = [
                'id' => (string) Str::uuid(),
                'organization_id' => $organization,
                'position' => count($lines) + 1,
                'label' => $line['label'],
                'quantity' => $line['quantity'],
                'unit_price' => $unitPrice,
                'tax_rate' => intdiv($taxRate, 1000).'.'.str_pad((string) ($taxRate % 1000), 3, '0', STR_PAD_LEFT),
                'tax_amount' => $lineTax,
                'total_amount' => $amount + $lineTax,
            ];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins un article.']);
        }

        $id = (string) Str::uuid();
        $address = $customer->billingAddress;

        DB::transaction(function () use ($request, $organization, $customer, $address, $lines, $subtotal, $tax, $currency, $id): void {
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

        $correlationId = trim((string) $request->header('X-Correlation-Id')) ?: (string) Str::uuid7();
        event(new InvoiceGenerated(
            organizationId: $organization,
            correlationId: $correlationId,
            invoiceId: $id,
            customerId: (string) $customer->id,
            orderId: null,
            source: 'manual',
            totalAmount: $subtotal + $tax,
            currency: $currency,
        ));

        if ($request->expectsJson()) {
            return response()->json(['data' => [
                'id' => $id,
                'customer_id' => $customer->id,
                'source' => 'manual',
                'status' => 'draft',
                'currency' => $currency,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $subtotal + $tax,
            ]], 201);
        }

        $response = $context->permits((int) $request->user()->id, (string) $organization, 'billing.invoice.read')
            ? redirect()->route('billing.invoices.show', $id)
            : redirect()->route('billing.invoices.create');

        return $response->with('billing_draft_saved', true);
    }

    private function scaledDecimal(string $value, int $scale): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $whole * (10 ** $scale)) + (int) str_pad(substr($fraction, 0, $scale), $scale, '0');
    }

    private function roundDivide(int $value, int $divisor): int
    {
        return intdiv($value + intdiv($divisor, 2), $divisor);
    }

    private function multiplyPercent(int $amount, int $rate): int
    {
        $divisor = 100_000;
        $whole = intdiv($amount, $divisor) * $rate;
        $remainder = $amount % $divisor;

        return $whole + $this->roundDivide($remainder * $rate, $divisor);
    }

    private function currencyFor(string $organizationId): string
    {
        $contract = 'Afree\\Organisation\\Contracts\\Services\\OrganizationProfileQuery';
        $currency = config('billing.default_currency', 'XAF');
        if (app()->bound($contract)) {
            $currency = app($contract)->currencyFor($organizationId, (string) $currency);
        }

        return Money::normalizeCurrency((string) $currency);
    }
}
