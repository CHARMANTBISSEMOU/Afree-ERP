<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Application\CounterCatalog;
use Afree\Billing\Contracts\Events\InvoiceGenerated;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\WalkInCustomer;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Création manuelle d'une facture en brouillon, sans numéro. */
final class ManualInvoiceController
{
    private const MAX_LINES = 50;

    public function __construct(private readonly CounterCatalog $catalog) {}

    public function create(Request $request, PartnerSearch $partners, OrganizationContext $context): View
    {
        $organization = (string) $request->attributes->get('organization_id');
        $currency = $this->catalog->currency($organization);
        $catalogEnabled = $this->canUseCatalog($request, $context, $organization);
        $counterLines = [];
        if ($catalogEnabled) {
            foreach (array_slice((array) $request->old('lines', []), 0, self::MAX_LINES) as $line) {
                $id = is_array($line) ? ($line['catalog_id'] ?? null) : null;
                $quantity = is_array($line) ? ($line['quantity'] ?? '') : '';
                if (! is_string($id) || ! Str::isUuid($id) || ! is_scalar($quantity)) {
                    continue;
                }
                try {
                    $product = $this->catalog->find($organization, $id, $currency);
                } catch (BillingException) {
                    continue;
                }
                if ($product !== null) {
                    $counterLines[$id] = ['product' => $product, 'quantity' => (string) $quantity];
                }
            }
        }

        return view('billing::invoices.create', [
            'customers' => $partners->search($organization, '', 'customer', 100),
            'currency' => $currency,
            'catalogEnabled' => $catalogEnabled,
            'counterLines' => array_values($counterLines),
            'maxLines' => self::MAX_LINES,
            'canReadInvoices' => $context->permits((int) $request->user()->id, $organization, 'billing.invoice.read'),
        ]);
    }

    public function store(Request $request, CustomerQuery $customers, OrganizationContext $context): RedirectResponse|JsonResponse
    {
        $organization = (string) $request->attributes->get('organization_id');
        $currency = $this->catalog->currency($organization);
        $counter = $request->boolean('counter');

        // Accept the decimal separator commonly entered in French without changing the amounts.
        if (is_array($rawLines = $request->input('lines')) && count($rawLines) <= self::MAX_LINES) {
            foreach ($rawLines as &$line) {
                if (is_array($line)) {
                    if (isset($line['catalog_id']) && is_string($line['catalog_id'])) {
                        $line['catalog_id'] = strtolower($line['catalog_id']);
                    }
                    foreach (['quantity', 'unit_price', 'tax_rate', 'seen_unit_price', 'seen_tax_rate'] as $field) {
                        if (isset($line[$field]) && is_string($line[$field])) {
                            $line[$field] = str_replace(',', '.', $line[$field]);
                        }
                    }
                }
            }
            unset($line);
            $request->merge(['lines' => $rawLines]);
        }

        $walkIn = $request->input('customer_id') === WalkInCustomer::FORM_VALUE;
        $data = $request->validate([
            'customer_id' => $walkIn ? ['required', 'string'] : ['required', 'uuid'],
            'counter' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*' => [$counter ? 'array:catalog_id,quantity,seen_unit_price,seen_tax_rate' : 'array'],
            'lines.*.catalog_id' => $counter ? ['required', 'uuid', 'distinct:strict'] : ['nullable', 'uuid'],
            'lines.*.label' => ['nullable', 'string', 'max:190'],
            'lines.*.quantity' => [$counter ? 'required' : 'nullable', 'required_with:lines.*.label,lines.*.catalog_id', 'numeric', 'regex:/^\d{1,7}(?:\.\d{1,3})?$/D', 'gt:0', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'required_with:lines.*.label', 'numeric', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D', 'min:0', 'max:1000000000'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'regex:/^\d{1,3}(?:\.\d{1,3})?$/D', 'min:0', 'max:100'],
            'lines.*.seen_unit_price' => ['nullable', 'numeric', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D', 'min:0', 'max:1000000000'],
            'lines.*.seen_tax_rate' => ['nullable', 'numeric', 'regex:/^\d{1,3}(?:\.\d{1,3})?$/D', 'min:0', 'max:100'],
        ], [
            'lines.required' => 'Ajoutez au moins un article.',
            'lines.max' => 'La facture ne peut pas dépasser '.self::MAX_LINES.' lignes.',
            'lines.*.array' => 'Pour une vente en caisse, seuls les articles du catalogue et leurs quantités peuvent être envoyés.',
            'lines.*.catalog_id.required' => 'Sélectionnez un article du Catalogue.',
            'lines.*.catalog_id.distinct' => 'Indiquez une seule quantité par article dans le panier.',
            'lines.*.quantity.required_with' => 'Indiquez une quantité pour chaque article.',
            'lines.*.quantity.regex' => 'La quantité peut contenir jusqu’à trois décimales.',
            'lines.*.quantity.gt' => 'La quantité doit être strictement positive.',
            'lines.*.unit_price.required_with' => 'Indiquez le prix unitaire de chaque article.',
            'lines.*.unit_price.regex' => 'Le prix unitaire peut contenir jusqu’à deux décimales.',
            'lines.*.tax_rate.regex' => 'Le taux de taxe peut contenir jusqu’à trois décimales.',
            'lines.*.tax_rate.max' => 'Le taux de taxe ne peut pas dépasser 100 %.',
        ]);

        // Pour un client nommé, conserver les mêmes contrôles d’activité et de périmètre.
        $customer = null;
        if (! $walkIn) {
            try {
                $customer = $customers->requireActive($organization, $data['customer_id']);
            } catch (PartnerNotFound|PartnerArchived) {
                throw ValidationException::withMessages(['customer_id' => 'Client introuvable ou archivé.']);
            }
        }

        $lines = [];
        $subtotal = 0;
        $tax = 0;
        $total = 0;
        $catalogEnabled = $this->canUseCatalog($request, $context, $organization);
        $verifiedProducts = [];
        foreach ($data['lines'] as $index => $line) {
            $catalogId = $line['catalog_id'] ?? null;
            $label = $line['label'] ?? '';
            if ($catalogId === null && $label === '') {
                continue;
            }
            $amountSource = $line['unit_price'] ?? null;
            $rateSource = $line['tax_rate'] ?? '0';
            if ($catalogId !== null) {
                try {
                    $product = $verifiedProducts[$catalogId] ??= $catalogEnabled
                        ? $this->catalog->find($organization, $catalogId, $currency) : null;
                } catch (BillingException $e) {
                    throw ValidationException::withMessages(['lines.'.$index.'.catalog_id' => $e->getMessage()]);
                }
                if ($product === null) {
                    throw ValidationException::withMessages(['lines.'.$index.'.catalog_id' => 'Cet article du catalogue n’est plus accessible.']);
                }
                $label = $product['name'];
                $amountSource = $product['unit_price'];
                $rateSource = $product['tax_rate'];
            }
            $quantity = $this->scaledDecimal((string) $line['quantity'], 3);
            try {
                $unitPrice = Money::parseToMinorUnits((string) $amountSource, $currency);
                $seenPrice = isset($line['seen_unit_price']) ? Money::parseToMinorUnits((string) $line['seen_unit_price'], $currency) : null;
            } catch (BillingException $exception) {
                throw ValidationException::withMessages(['lines' => $exception->getMessage()]);
            }
            $taxRate = $this->scaledDecimal((string) $rateSource, 3);
            if ($counter && (($seenPrice !== null && $seenPrice !== $unitPrice)
                || (isset($line['seen_tax_rate']) && $this->scaledDecimal((string) $line['seen_tax_rate'], 3) !== $taxRate))) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.catalog_id' => 'Le tarif de « '.$label.' » a changé dans le Catalogue. Vérifiez le panier actualisé avant de réessayer.',
                ]);
            }
            // Split the multiplication so fractional quantities remain exact at the permitted limits.
            $amount = intdiv($quantity, 1000) * $unitPrice + $this->roundDivide(($quantity % 1000) * $unitPrice, 1000);
            $lineTax = $this->multiplyPercent($amount, $taxRate);
            if ($amount + $lineTax > PHP_INT_MAX - $total) {
                throw ValidationException::withMessages(['lines' => 'Le total de cette facture dépasse la limite autorisée.']);
            }
            $subtotal += $amount;
            $tax += $lineTax;
            $total += $amount + $lineTax;
            $lines[] = [
                'id' => (string) Str::uuid(),
                'organization_id' => $organization,
                'position' => count($lines) + 1,
                'label' => $label,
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
        $customerId = $customer?->id ?? $id;
        $address = $customer?->billingAddress;

        DB::transaction(function () use ($request, $organization, $customer, $customerId, $address, $lines, $subtotal, $tax, $currency, $id): void {
            DB::table('billing_invoices')->insert([
                'id' => $id,
                'organization_id' => $organization,
                'customer_id' => $customerId,
                'source' => 'manual',
                'status' => 'draft',
                'customer_name' => $customer?->name ?? WalkInCustomer::NAME,
                'customer_tax_id' => $customer?->taxId,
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
            customerId: $customerId,
            orderId: null,
            source: 'manual',
            totalAmount: $subtotal + $tax,
            currency: $currency,
        ));

        if ($request->expectsJson()) {
            return response()->json(['data' => [
                'id' => $id,
                'customer_id' => $customerId,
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

    private function canUseCatalog(Request $request, OrganizationContext $context, string $organization): bool
    {
        if (! $this->catalog->isActive($organization)) {
            return false;
        }
        $rights = $context->permissionSet((int) $request->user()->id, $organization);

        return isset($rights[ModuleLifecycle::permission('afree_catalog')], $rights['catalog.product.read']);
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
}
