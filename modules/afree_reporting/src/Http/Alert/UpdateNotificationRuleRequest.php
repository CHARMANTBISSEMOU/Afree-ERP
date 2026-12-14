<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Alert;

use Illuminate\Foundation\Http\FormRequest;

/** Validation de la modification d'un réglage d'alerte. Les droits sont contrôlés par le middleware de la route. */
final class UpdateNotificationRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'threshold' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
