<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StorePurchaseOrderRequest extends FormRequest
{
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
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.ordered_qty' => ['required', 'string', 'max:24'],
            'lines.*.negotiated_unit_price' => ['required', 'string', 'max:24'],
            'lines.*.tax_rate' => ['nullable', 'string', 'max:16'],
        ];
    }
}
