<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // À renforcer quand le dossier employé (M1) existera : le dossier doit exister dans l'organisation.
            'employee_id' => ['required', 'uuid'],
        ];
    }
}
