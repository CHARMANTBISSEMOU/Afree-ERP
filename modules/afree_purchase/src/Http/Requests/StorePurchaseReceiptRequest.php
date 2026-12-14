<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StorePurchaseReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $lines = array_filter($lines, static fn (mixed $line): bool => ! is_array($line)
                || (isset($line['quantity']) && trim((string) $line['quantity']) !== ''));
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
            'warehouse_id' => ['required', 'uuid'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_line_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'string', 'max:24'],
        ];
    }
}
