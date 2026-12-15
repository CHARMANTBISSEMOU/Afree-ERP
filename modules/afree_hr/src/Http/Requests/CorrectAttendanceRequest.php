<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;

final class CorrectAttendanceRequest extends FormRequest
{
    /** Droit réellement attribué, sans repli sur la permission du module. */
    public function authorize(): bool
    {
        return app(OrganizationContext::class)->permits(
            (int) $this->user()->id,
            (string) $this->attributes->get('organization_id'),
            'hr.attendance.correct',
        );
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // ISO 8601 avec décalage, par exemple 2026-12-14T17:00:00+01:00.
            'check_in_at' => ['nullable', 'date', 'required_without:check_out_at'],
            'check_out_at' => ['nullable', 'date', 'required_without:check_in_at'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
