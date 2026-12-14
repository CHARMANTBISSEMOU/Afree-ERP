<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Requests;

use Afree\Billing\Domain\Money;
use Illuminate\Foundation\Http\FormRequest;

final class AllocatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.invoice_id' => ['required', 'uuid'],
            'allocations.*.amount' => ['nullable'],
        ];
    }

    /** @return list<array{invoice_id: string, amount: int}> */
    public function resolvedAllocations(string $currency): array
    {
        $rawList = $this->input('allocations', []);
        if (! is_array($rawList)) {
            return [];
        }

        $isApi = str_starts_with($this->path(), 'api/') || $this->expectsJson();
        $items = [];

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
}
