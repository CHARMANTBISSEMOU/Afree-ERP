<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Requests;

use Afree\Billing\Contracts\Exceptions\InvalidPaymentException;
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
        $headerKey = $this->header('Idempotency-Key');
        if (is_string($headerKey) && trim($headerKey) !== '' && ! $this->filled('idempotency_key')) {
            $this->merge(['idempotency_key' => trim($headerKey)]);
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
                throw new InvalidPaymentException('Le montant du paiement doit être strictement positif.');
            }

            return $raw;
        }

        $parsed = Money::parseToMinorUnits(is_int($raw) ? $raw : (string) $raw, $currency);
        if ($parsed <= 0) {
            throw new InvalidPaymentException('Le montant du paiement doit être strictement positif.');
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

            if ($isApi && is_int($rawAmount)) {
                $amount = $rawAmount;
            } else {
                $amount = Money::parseToMinorUnits(is_int($rawAmount) ? $rawAmount : (string) $rawAmount, $currency);
            }

            // Dans le formulaire Web, une ligne laissée à 0 signifie « ne pas imputer cette facture ».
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
