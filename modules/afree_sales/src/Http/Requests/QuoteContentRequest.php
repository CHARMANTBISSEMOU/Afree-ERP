<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Contenu d'un devis (création et modification du brouillon). Le droit est vérifié par la route. */
final class QuoteContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'uuid'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'lines.*.discount_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ];
    }

    /** @return list<array{product_id: string, quantity: string, discount_percent?: string}> */
    public function lineInputs(): array
    {
        $out = [];
        foreach ($this->validated('lines') as $line) {
            $item = ['product_id' => (string) $line['product_id'], 'quantity' => (string) $line['quantity']];
            if (isset($line['discount_percent'])) {
                $item['discount_percent'] = (string) $line['discount_percent'];
            }
            $out[] = $item;
        }

        return $out;
    }
}
