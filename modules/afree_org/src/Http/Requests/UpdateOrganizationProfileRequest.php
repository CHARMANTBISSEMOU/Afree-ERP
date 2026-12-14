<?php

declare(strict_types=1);

namespace Afree\Organisation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation centralisée de la mise à jour du profil officiel d'organisation via API.
 *
 * Le champ organization_id n'est jamais accepté en entrée : l'organisation active
 * est toujours résolue côté serveur par le contexte de session.
 */
final class UpdateOrganizationProfileRequest extends FormRequest
{
    public const CURRENCIES = [
        'XAF', 'XOF', 'CDF', 'NGN', 'GHS', 'MAD', 'TND', 'ZAR',
        'EUR', 'USD', 'GBP', 'CAD', 'CHF', 'KES', 'GNF', 'RWF', 'MGA',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'raison_sociale' => ['required', 'string', 'max:150'],
            'numero_identification' => ['nullable', 'string', 'max:50'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'pays' => ['nullable', 'string', 'max:100'],
            'ville' => ['nullable', 'string', 'max:100'],
            'courriel' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:35', 'regex:/^[+0-9(). \x{00A0}-]+$/u'],
            'devise' => ['required', 'string', Rule::in(self::CURRENCIES)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'raison_sociale.required' => 'Indiquez le nom officiel de l’organisation.',
            'courriel.email' => 'Vérifiez l’adresse e-mail renseignée.',
            'telephone.regex' => 'Utilisez des chiffres, des espaces et éventuellement le préfixe +.',
            'devise.in' => 'Choisissez une devise ISO 4217 prise en charge.',
            'latitude.required_with' => 'Indiquez aussi la latitude.',
            'longitude.required_with' => 'Indiquez aussi la longitude.',
            'latitude.between' => 'La latitude doit être comprise entre −90 et 90.',
            'longitude.between' => 'La longitude doit être comprise entre −180 et 180.',
        ];
    }
}
