<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateApprovalRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'min_amount' => ['sometimes', 'string', 'max:24'],
            'max_amount' => ['nullable', 'string', 'max:24'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'required_approvals' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
