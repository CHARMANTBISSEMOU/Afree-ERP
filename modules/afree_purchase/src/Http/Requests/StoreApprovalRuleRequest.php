<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreApprovalRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'min_amount' => ['required', 'string', 'max:24'],
            'max_amount' => ['nullable', 'string', 'max:24'],
            'currency' => ['nullable', 'string', 'size:3'],
            'required_approvals' => ['required', 'integer', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
