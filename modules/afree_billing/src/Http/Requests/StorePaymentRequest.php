<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Requests;

use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        $headerKey = $this->header('Idempotency-Key');
        if (is_string($headerKey) && trim($headerKey) !== '' && ! $this->filled('idempotency_key')) {
            $updates['idempotency_key'] = trim($headerKey);
        }

        if ($this->filled('method') && ! $this->filled('method_code')) {
            $updates['method_code'] = trim((string) $this->input('method'));
        }

        if ($this->filled('paid_on') && ! $this->filled('payment_date')) {
            $updates['payment_date'] = trim((string) $this->input('paid_on'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $currencies = array_keys(Money::currencies());

        return [
            'customer_id' => ['required', 'uuid'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'method_code' => ['required', 'string', Rule::in(PaymentMethodCode::values())],
            'currency' => ['required', 'string', Rule::in($currencies)],
            'amount' => ['required'],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'min:1', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations.*.amount', 'uuid'],
            'allocations.*.amount' => ['nullable'],
        ];
    }

    public function resolvedCurrency(): string
    {
        return Money::normalizeCurrency((string) $this->validated('currency'));
    }

    public function resolvedAmount(): int
    {
        $currency = $this->resolvedCurrency();
        $raw = $this->input('amount');

        if ($this->isApiRequest() && is_int($raw)) {
            if ($raw <= 0) {
                throw BillingException::invalid('Le montant du paiement doit être strictement positif.');
            }

            return $raw;
        }

        $parsed = Money::parseToMinorUnits(is_int($raw) ? $raw : (string) $raw, $currency);
        if ($parsed <= 0) {
            throw BillingException::invalid('Le montant du paiement doit être strictement positif.');
        }

        return $parsed;
    }

    /** @return list<array{invoice_id: string, amount: int}> */
    public function resolvedAllocations(): array
    {
        $currency = $this->resolvedCurrency();
        $rawList = $this->input('allocations', []);
        if (! is_array($rawList)) {
            return [];
        }

        $items = [];
        $isApi = $this->isApiRequest();

        foreach ($rawList as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $invoiceId = trim((string) ($entry['invoice_id'] ?? ''));
            $rawAmount = $entry['amount'] ?? null;

            if ($invoiceId === '' || $rawAmount === null || $rawAmount === '') {
                continue;
            }

            $amount = ($isApi && is_int($rawAmount))
                ? $rawAmount
                : Money::parseToMinorUnits(is_int($rawAmount) ? $rawAmount : (string) $rawAmount, $currency);

            if (! $isApi && $amount === 0) {
                continue;
            }

            $items[] = [
                'invoice_id' => $invoiceId,
                'amount' => $amount,
            ];
        }

        return $items;
    }

    private function isApiRequest(): bool
    {
        return str_starts_with($this->path(), 'api/') || $this->expectsJson();
    }
}
