<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StorePurchaseOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $lines = array_filter($lines, static fn (mixed $line): bool => ! is_array($line)
                || collect(['product_id', 'ordered_qty', 'negotiated_unit_price'])
                    ->contains(static fn (string $key): bool => isset($line[$key]) && trim((string) $line[$key]) !== ''));
            $this->merge(['lines' => array_values($lines)]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'uuid'],
            'currency' => ['nullable', 'string', 'size:3'],
            'expected_delivery_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.ordered_qty' => ['required', 'string', 'max:24'],
            'lines.*.negotiated_unit_price' => ['required', 'string', 'max:24'],
            'lines.*.tax_rate' => ['nullable', 'string', 'max:16'],
        ];
    }
}
